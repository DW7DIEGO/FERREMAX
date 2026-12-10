<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

final class WompiController
{
    private function enabled(): void
    {
        abort_unless(config('ferremax.wompi_enabled') && str_starts_with((string) config('ferremax.wompi_public'), 'pub_test_')
            && str_starts_with((string) config('ferremax.wompi_private'), 'prv_test_')
            && config('ferremax.wompi_integrity') && config('ferremax.wompi_events'), 503, 'Wompi Sandbox no configurado');
    }

    public function checkout(Request $request, int $id)
    {
        $this->enabled();
        $uid = SessionController::user($request)->Id_Usuario;

        return DB::transaction(function () use ($uid, $id) {
            CheckoutController::lockStore();
            $order = DB::table('Pedido as p')->join('Cliente as c', 'c.Id_Cliente', '=', 'p.Id_Cliente')
                ->where('p.Id_Pedido', $id)->where('c.Id_Usuario', $uid)->first(['p.Total', 'p.Estado']);
            abort_unless($order, 404);
            $reservation = DB::table('Checkout_Web')->where('Id_Pedido', $id)->first();
            abort_unless($order->Estado === 'pendiente' && $reservation && ! $reservation->Liberado
                && $reservation->Expira_En > now('UTC')->format('Y-m-d H:i:s'), 409, 'Pedido sin reserva vigente');
            $reference = DB::table('Intento_Pago')->where('Id_Pedido', $id)->where('Proveedor', 'wompi')
                ->where('Estado', 'pendiente')->value('Clave');
            if (! $reference) {
                $reference = (string) Str::uuid();
                DB::table('Intento_Pago')->insert(['Clave' => $reference, 'Id_Pedido' => $id, 'Estado' => 'pendiente', 'Proveedor' => 'wompi']);
            }
            $amount = self::cents((string) $order->Total);
            $signature = hash('sha256', $reference.$amount.'COP'.config('ferremax.wompi_integrity'));
            $query = ['public-key' => config('ferremax.wompi_public'), 'currency' => 'COP',
                'amount-in-cents' => $amount, 'reference' => $reference, 'signature:integrity' => $signature];

            $return = config('ferremax.wompi_return');
            if ($return) {
                abort_unless(filter_var($return, FILTER_VALIDATE_URL) && parse_url($return, PHP_URL_SCHEME) === 'https', 503, 'Configura una URL HTTPS de retorno');
                $query['redirect-url'] = $return.(str_contains($return, '?') ? '&' : '?').'order='.$id;
            }

            return response()->json(['url' => 'https://checkout.wompi.co/p/?'.http_build_query($query)]);
        });
    }

    public static function cents(string $value): int
    {
        abort_unless(preg_match('/^([0-9]+)(?:\.([0-9]{1,2}))?$/D', $value, $parts), 409, 'Importe inválido');

        return ((int) $parts[1]) * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    public function webhook(Request $request)
    {
        $this->enabled();
        abort_unless($request->input('environment') === 'test' && $request->input('event') === 'transaction.updated', 400);
        $properties = $request->input('signature.properties');
        abort_unless(is_array($properties) && count($properties) > 0 && count($properties) <= 30, 400);
        $text = '';
        foreach ($properties as $property) {
            abort_unless(is_string($property), 400);
            $value = data_get($request->input('data', []), $property);
            abort_unless(is_scalar($value), 400);
            $text .= (string) $value;
        }
        abort_unless(is_int($request->input('timestamp')), 400);
        $expected = hash('sha256', $text.$request->input('timestamp').config('ferremax.wompi_events'));
        $checksum = $request->input('signature.checksum');
        abort_unless(is_string($checksum) && hash_equals($expected, strtolower($checksum)), 401);
        $transaction = $request->input('data.transaction');
        abort_unless(is_array($transaction) && is_string($transaction['id'] ?? null), 400);
        // Fetch authenticated provider data so signed-property omissions cannot alter an amount or reference.
        $this->reconcile($transaction['id']);

        return response()->json(['received' => true]);
    }

    public function refresh(Request $request, int $id)
    {
        $uid = SessionController::user($request)->Id_Usuario;
        abort_unless(DB::table('Pedido as p')->join('Cliente as c', 'c.Id_Cliente', '=', 'p.Id_Cliente')
            ->where('p.Id_Pedido', $id)->where('c.Id_Usuario', $uid)->exists(), 404);
        $transaction = $request->input('transaction');
        abort_unless(is_string($transaction), 400);
        $this->enabled();
        $response = Http::withToken(config('ferremax.wompi_private'))->acceptJson()->timeout(15)
            ->get('https://sandbox.wompi.co/v1/transactions/'.rawurlencode($transaction));
        abort_unless($response->successful(), 502, 'Wompi no responde');
        $reference = $response->json('data.reference');
        abort_unless(is_string($reference) && DB::table('Intento_Pago')->where('Clave', $reference)
            ->where('Id_Pedido', $id)->where('Proveedor', 'wompi')->exists(), 404);
        $this->reconcile($transaction);

        return response()->json(['message' => 'Estado verificado en Wompi']);
    }

    public function reconcile(string $transaction): void
    {
        $this->enabled();
        abort_unless(preg_match('/^[a-zA-Z0-9-]{1,100}$/D', $transaction), 400);
        $response = Http::withToken(config('ferremax.wompi_private'))->acceptJson()->timeout(15)
            ->get('https://sandbox.wompi.co/v1/transactions/'.$transaction);
        abort_unless($response->successful(), 502, 'No se pudo consultar Wompi');
        $data = $response->json('data');
        abort_unless(is_array($data) && ($data['id'] ?? null) === $transaction, 502);
        DB::transaction(function () use ($data) {
            CheckoutController::lockStore();
            $attempt = DB::table('Intento_Pago')->where('Clave', $data['reference'] ?? '')->where('Proveedor', 'wompi')->first();
            abort_unless($attempt, 404);
            $order = DB::table('Pedido as p')->join('Cliente as c', 'c.Id_Cliente', '=', 'p.Id_Cliente')
                ->where('p.Id_Pedido', $attempt->Id_Pedido)->first(['p.Total', 'p.Estado', 'c.Id_Usuario']);
            abort_unless($order && ($data['currency'] ?? '') === 'COP' && is_int($data['amount_in_cents'] ?? null)
                && self::cents((string) $order->Total) === $data['amount_in_cents'], 409, 'Importe o moneda no coincide');
            $status = ['PENDING' => 'pendiente', 'APPROVED' => 'pagado', 'DECLINED' => 'rechazado', 'VOIDED' => 'cancelado', 'ERROR' => 'error'][$data['status'] ?? ''] ?? null;
            abort_unless($status, 400);
            if (in_array($attempt->Estado, ['pagado', 'incidencia'], true)) {
                return;
            }
            DB::table('Intento_Pago')->where('Clave', $attempt->Clave)->update(['Estado' => $status, 'Transaccion' => $data['id']]);
            if ($status !== 'pagado') {
                return;
            }
            $reservation = DB::table('Checkout_Web')->where('Id_Pedido', $attempt->Id_Pedido)->first();
            if ($order->Estado !== 'pendiente' || ! $reservation || $reservation->Liberado
                || $reservation->Expira_En <= now('UTC')->format('Y-m-d H:i:s')) {
                DB::table('Intento_Pago')->where('Clave', $attempt->Clave)->update(['Estado' => 'incidencia']);
                StoreAdminController::audit($order->Id_Usuario, 'Pago Wompi requiere revisión por reserva o estado #'.$attempt->Id_Pedido, 'Pedido', $attempt->Id_Pedido);

                return;
            }
            $id = $attempt->Id_Pedido;
            CheckoutController::sale($id, $order->Id_Usuario, $order->Total);
            DB::table('Pago')->whereIn('Id_Venta', DB::table('Venta')->where('Id_Pedido', $id)->select('Id_Venta'))
                ->update(['Metodo_Pago' => 'wompi_sandbox', 'Referencia' => $data['id']]);
            DB::table('Pedido')->where('Id_Pedido', $id)->update(['Estado' => 'pagado']);
            DB::table('Envio')->where('Id_Pedido', $id)->update(['Estado' => 'pagado']);
            DB::table('Historial_Pedido')->insert(['Id_Pedido' => $id, 'Id_Usuario' => $order->Id_Usuario,
                'Estado_Anterior' => 'pendiente', 'Estado_Nuevo' => 'pagado', 'Motivo' => 'Wompi Sandbox verificado']);
            DB::table('Aviso_Pedido')->insertOrIgnore(['Id_Pedido' => $id]);
        });
    }
}
