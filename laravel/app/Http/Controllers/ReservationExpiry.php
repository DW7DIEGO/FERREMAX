<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

final class ReservationExpiry
{
    public static function run(): int
    {
        return DB::transaction(function () {
            CheckoutController::lockStore();
            $expired = DB::table('Checkout_Web as x')->join('Pedido as p', 'p.Id_Pedido', '=', 'x.Id_Pedido')
                ->where('x.Liberado', false)->where('x.Expira_En', '<=', now('UTC')->format('Y-m-d H:i:s'))
                ->where('p.Estado', 'pendiente')->get(['x.Id_Pedido', 'x.Id_Usuario']);
            foreach ($expired as $order) {
                foreach (DB::table('Detalle_Pedido')->where('Id_Pedido', $order->Id_Pedido)->get() as $item) {
                    DB::table('Inventario')->where('Id_Producto', $item->Id_Producto)->increment('Stock_Total', $item->Cantidad);
                    DB::table('Movimiento_Inventario')->insert([
                        'Id_Producto' => $item->Id_Producto, 'Id_Usuario' => $order->Id_Usuario,
                        'Id_Pedido' => $order->Id_Pedido, 'Tipo_Movimiento' => 'entrada',
                        'Cantidad' => $item->Cantidad, 'Motivo' => 'Reserva vencida',
                    ]);
                }
                DB::table('Pedido')->where('Id_Pedido', $order->Id_Pedido)->update(['Estado' => 'cancelado']);
                DB::table('Envio')->where('Id_Pedido', $order->Id_Pedido)->update(['Estado' => 'cancelado']);
                DB::table('Checkout_Web')->where('Id_Pedido', $order->Id_Pedido)->update(['Liberado' => true]);
                DB::table('Historial_Pedido')->insert([
                    'Id_Pedido' => $order->Id_Pedido, 'Id_Usuario' => $order->Id_Usuario,
                    'Estado_Anterior' => 'pendiente', 'Estado_Nuevo' => 'cancelado', 'Motivo' => 'Reserva vencida',
                ]);
            }

            return $expired->count();
        }, 3);
    }
}
