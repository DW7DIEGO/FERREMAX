<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class OrderAdminController
{
    private function orders()
    {
        return DB::table('Pedido as p')->join('Cliente as c', 'p.Id_Cliente', '=', 'c.Id_Cliente')
            ->join('Usuario as u', 'c.Id_Usuario', '=', 'u.Id_Usuario');
    }

    public function index(Request $request)
    {
        SessionController::user($request, true);
        $orders = $this->orders()->orderByDesc('p.Id_Pedido')->select(
            'p.Id_Pedido as id', 'p.Fecha as date', 'p.Total as total', 'p.Estado as status', 'u.Nombre as customer', 'u.Correo as email'
        )->selectRaw('(SELECT COALESCE(SUM(Cantidad),0) FROM Detalle_Pedido WHERE Id_Pedido=p.Id_Pedido) as units')->get();

        return response()->json(['orders' => $orders]);
    }

    public function show(Request $request, int $id)
    {
        SessionController::user($request, true);
        $order = $this->orders()->leftJoin('Direccion as d', 'd.Id_Direccion', '=', 'p.Id_Direccion')
            ->leftJoin('Envio as e', 'e.Id_Pedido', '=', 'p.Id_Pedido')->where('p.Id_Pedido', $id)
            ->select('p.Id_Pedido as id_pedido', 'p.Fecha as fecha_pedido', 'p.Total as total', 'p.Estado as estado',
                'u.Nombre as nombre', 'u.Correo as email', 'u.Id_Usuario as id_usuario')
            ->selectRaw("COALESCE(d.Direccion,'') as direccion, COALESCE(d.Ciudad,'') as ciudad,
                COALESCE(p.Telefono_Contacto,'') as telefono, COALESCE(e.Metodo,'standard') as envio, COALESCE(e.Tarifa,0) as costo_envio,
                (SELECT COALESCE(SUM(Cantidad),0) FROM Detalle_Pedido WHERE Id_Pedido=p.Id_Pedido) as unidades")->first();
        abort_unless($order, 404, 'Pedido no encontrado');
        $items = DB::table('Detalle_Pedido as d')->join('Producto as p', 'p.Id_Producto', '=', 'd.Id_Producto')
            ->where('d.Id_Pedido', $id)->select('d.Cantidad as cantidad', 'd.Precio_Unitario as precio_unit')
            ->selectRaw('COALESCE(d.Nombre_Producto,p.Nombre) as nombre')->get();
        $history = DB::table('Historial_Pedido')->where('Id_Pedido', $id)->orderBy('Id_Historial')
            ->get(['Estado_Anterior as anterior', 'Estado_Nuevo as nuevo', 'Fecha_Cambio as fecha', 'Motivo as motivo']);

        return response()->json(compact('order', 'items', 'history'));
    }

    public function update(Request $request, int $id)
    {
        $uid = SessionController::user($request, true)->Id_Usuario;
        $status = $request->input('status');
        $transitions = ['pendiente' => ['pagado', 'cancelado'], 'pagado' => ['preparacion', 'enviado', 'cancelado'], 'preparacion' => ['enviado', 'cancelado'],
            'enviado' => ['entregado', 'cancelado'], 'entregado' => ['cancelado'], 'cancelado' => []];
        abort_unless(is_string($status) && isset($transitions[$status]), 400, 'Estado inválido');
        DB::transaction(function () use ($id, $status, $uid, $transitions) {
            CheckoutController::lockStore();
            $order = DB::table('Pedido')->where('Id_Pedido', $id)->first();
            abort_unless($order, 404, 'Pedido no encontrado');
            if ($status === $order->Estado) {
                return;
            }
            abort_unless(in_array($status, $transitions[$order->Estado] ?? [], true), 409, 'Cambio de estado no permitido');
            if ($status === 'pagado') {
                $tracking = DB::table('Checkout_Web')->where('Id_Pedido', $id)->first();
                abort_if($tracking && ($tracking->Liberado || $tracking->Expira_En <= now('UTC')->format('Y-m-d H:i:s')), 409, 'Reserva vencida. Libera la reserva y crea un nuevo pedido.');
                CheckoutController::sale($id, $uid, $order->Total);
            }
            if ($status === 'cancelado') {
                foreach (DB::table('Detalle_Pedido')->where('Id_Pedido', $id)->get() as $item) {
                    DB::table('Inventario')->where('Id_Producto', $item->Id_Producto)->increment('Stock_Total', $item->Cantidad,
                        ['Fecha_Actualizacion' => DB::raw('CURRENT_TIMESTAMP')]);
                    DB::table('Movimiento_Inventario')->insert(['Id_Producto' => $item->Id_Producto, 'Id_Usuario' => $uid,
                        'Id_Pedido' => $id, 'Tipo_Movimiento' => 'entrada', 'Cantidad' => $item->Cantidad, 'Motivo' => 'Cancelacion de pedido']);
                }
                DB::table('Venta')->where('Id_Pedido', $id)->update(['Estado' => 'cancelada']);
                DB::table('Pago')->whereIn('Id_Venta', DB::table('Venta')->where('Id_Pedido', $id)->select('Id_Venta'))->update(['Estado' => 'anulado']);
            }
            DB::table('Pedido')->where('Id_Pedido', $id)->update(['Estado' => $status]);
            DB::table('Envio')->where('Id_Pedido', $id)->update(['Estado' => $status]);
            DB::table('Historial_Pedido')->insert(['Id_Pedido' => $id, 'Id_Usuario' => $uid, 'Estado_Anterior' => $order->Estado,
                'Estado_Nuevo' => $status, 'Motivo' => 'Cambio administrativo']);
            StoreAdminController::audit($uid, 'Pedido #'.$id.': '.$status, 'Pedido', $id);
        }, 3);

        return response()->json(['order' => ['id' => $id, 'status' => $status]]);
    }

    public function stats(Request $request)
    {
        SessionController::user($request, true);
        $sales = DB::table('Venta')->where('Estado', 'confirmada');
        $day = now('America/Bogota')->toImmutable()->startOfDay();
        $products = DB::table('Producto as p')->where('p.Estado_Publicacion', 'activo');
        $orders = DB::table('Pedido');

        return response()->json(['stats' => [
            'todaySales' => (float) (clone $sales)->where('Fecha_Venta', '>=', $day->utc()->toDateTimeString())
                ->where('Fecha_Venta', '<', $day->addDay()->utc()->toDateTimeString())->sum('Total'),
            'activeOrders' => (clone $orders)->whereIn('Estado', ['pendiente', 'pagado', 'preparacion', 'enviado'])->count(),
            'sales' => (float) $sales->sum('Total'),
            'orders' => $orders->count(),
            'pendingOrders' => (clone $orders)->where('Estado', 'pendiente')->count(),
            'customers' => DB::table('Usuario as u')->join('Rol as r', 'u.Id_Rol', '=', 'r.Id_Rol')->where('r.Nombre_Rol', 'cliente')->count(),
            'products' => $products->count(),
            'lowStock' => (clone $products)->join('Inventario as i', 'i.Id_Producto', '=', 'p.Id_Producto')
                ->whereRaw('i.Stock_Total <= GREATEST(i.Stock_Minimo,5)')->count(),
            'recentOrders' => $this->orders()->orderByDesc('p.Id_Pedido')->limit(6)
                ->get(['p.Id_Pedido as id', 'p.Fecha as date', 'p.Total as total', 'p.Estado as status', 'u.Nombre as customer']),
        ]]);
    }
}
