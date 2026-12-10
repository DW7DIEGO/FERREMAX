<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class OrderNotificationController
{
    public function index(Request $request)
    {
        SessionController::user($request, true);
        $notifications = DB::table('Aviso_Pedido as a')->join('Pedido as p', 'p.Id_Pedido', '=', 'a.Id_Pedido')
            ->whereNull('a.Leido_En')->orderByDesc('a.Creado_En')
            ->limit(100)->get(['a.Id_Pedido as id', 'a.Creado_En as date', 'p.Total as total', 'p.Estado as status']);

        return response()->json(['notifications' => $notifications]);
    }

    public function incidents(Request $request)
    {
        SessionController::user($request, true);

        return response()->json(['incidents' => DB::table('Intento_Pago')->where('Estado', 'incidencia')
            ->orderByDesc('Fecha')->limit(100)->get(['Clave', 'Id_Pedido', 'Transaccion', 'Fecha'])]);
    }

    public function read(Request $request, int $id)
    {
        $user = SessionController::user($request, true);
        abort_unless(DB::table('Aviso_Pedido')->where('Id_Pedido', $id)->exists(), 404);
        DB::table('Aviso_Pedido')->where('Id_Pedido', $id)->whereNull('Leido_En')
            ->update(['Leido_En' => now('UTC'), 'Leido_Por' => $user->Id_Usuario]);

        return response()->json(['message' => 'Aviso leído']);
    }
}
