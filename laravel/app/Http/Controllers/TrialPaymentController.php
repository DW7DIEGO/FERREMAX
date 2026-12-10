<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TrialPaymentController
{
    public function show(Request $request, int $id)
    {
        $uid = SessionController::user($request)->Id_Usuario;
        $order = DB::table('Pedido as p')->join('Cliente as c', 'c.Id_Cliente', '=', 'p.Id_Cliente')
            ->where('p.Id_Pedido', $id)->where('c.Id_Usuario', $uid)
            ->first(['p.Id_Pedido as id', 'p.Total as total', 'p.Estado as status']);
        abort_unless($order, 404, 'Pedido no encontrado');

        return response()->json(['order' => $order, 'simulation' => app()->environment(['local', 'testing']) && config('ferremax.trial_payments')]);
    }

    public function simulate(Request $request, int $id)
    {
        abort_unless(app()->environment(['local', 'testing']) && config('ferremax.trial_payments'), 404);
        $uid = SessionController::user($request)->Id_Usuario;
        ReservationExpiry::run();
        $key = $request->input('requestId');
        abort_unless(is_string($key) && preg_match('/^[a-f0-9-]{36}$/D', $key), 400, 'Identificador de intento inv?lido');
        $outcome = $request->input('outcome');
        abort_unless(in_array($outcome, ['approved', 'declined', 'pending'], true), 400, 'Resultado inválido');

        return DB::transaction(function () use ($uid, $id, $outcome, $key) {
            CheckoutController::lockStore();
            $order = DB::table('Pedido as p')->join('Cliente as c', 'c.Id_Cliente', '=', 'p.Id_Cliente')
                ->where('p.Id_Pedido', $id)->where('c.Id_Usuario', $uid)
                ->first(['p.Total', 'p.Estado']);
            abort_unless($order, 404, 'Pedido no encontrado');
            abort_unless(in_array($order->Estado, ['pendiente', 'pagado'], true), 409, 'El pedido ya no admite pagos');
            if ($order->Estado === 'pagado') {
                return response()->json(['status' => 'pagado']);
            }
            $previous = DB::table('Intento_Pago')->where('Clave', $key)->first();
            if ($previous) {
                abort_unless((int) $previous->Id_Pedido === $id, 409, 'Intento asociado a otro pedido');

                return response()->json(['status' => $previous->Estado]);
            }
            $status = ['approved' => 'pagado', 'declined' => 'rechazado', 'pending' => 'pendiente'][$outcome];
            DB::table('Intento_Pago')->insert(['Clave' => $key, 'Id_Pedido' => $id, 'Estado' => $status]);
            if ($outcome === 'approved') {
                CheckoutController::sale($id, $uid, $order->Total);
                DB::table('Pago')->whereIn('Id_Venta', DB::table('Venta')->where('Id_Pedido', $id)->select('Id_Venta'))
                    ->update(['Metodo_Pago' => 'simulado', 'Referencia' => 'SIMULADO-'.$id]);
                DB::table('Pedido')->where('Id_Pedido', $id)->update(['Estado' => 'pagado']);
                DB::table('Historial_Pedido')->insert(['Id_Pedido' => $id, 'Id_Usuario' => $uid,
                    'Estado_Anterior' => 'pendiente', 'Estado_Nuevo' => 'pagado', 'Motivo' => 'Pago local simulado']);
                DB::table('Aviso_Pedido')->insertOrIgnore(['Id_Pedido' => $id]);
                StoreAdminController::audit($uid, 'Nuevo pedido pagado (simulado) #'.$id, 'Pedido', $id);
            }

            return response()->json(['status' => $status]);
        }, 3);
    }
}
