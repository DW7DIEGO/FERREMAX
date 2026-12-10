<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class OrdersController
{
    private function orders()
    {
        return DB::table('Pedido as p')->join('Cliente as c', 'p.Id_Cliente', '=', 'c.Id_Cliente')
            ->join('Usuario as u', 'u.Id_Usuario', '=', 'c.Id_Usuario')
            ->select('p.Id_Pedido as id', 'p.Fecha as date', 'p.Total as total', 'p.Estado as status');
    }

    public function index(Request $request)
    {
        $user = SessionController::user($request);

        return response()->json(['orders' => $this->orders()->where('u.Id_Usuario', $user->Id_Usuario)->orderByDesc('p.Id_Pedido')->get()]);
    }

    public function show(Request $request, int $id)
    {
        $user = SessionController::user($request);
        $order = $this->orders()->where('u.Id_Usuario', $user->Id_Usuario)->where('p.Id_Pedido', $id)->first();
        abort_unless($order, 404, 'Pedido no encontrado');
        $items = DB::table('Detalle_Pedido as d')->join('Producto as p', 'd.Id_Producto', '=', 'p.Id_Producto')->where('d.Id_Pedido', $id)
            ->select('d.Cantidad as quantity', 'd.Precio_Unitario as price')->selectRaw('COALESCE(d.Nombre_Producto,p.Nombre) as name')->get();

        return response()->json(['order' => $order, 'items' => $items]);
    }

    public function sales(Request $request)
    {
        SessionController::user($request, true);
        $v = Validator::make($request->query(), [
            'from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from',
        ]);
        abort_if($v->fails(), 400, $v->errors()->first());
        $dates = $v->validated();
        $timeZone = 'America/Bogota';
        $start = CarbonImmutable::parse($dates['from'], $timeZone)->utc();
        $end = CarbonImmutable::parse($dates['to'], $timeZone)->addDay()->utc();
        $rows = $this->orders()->addSelect('u.Nombre as customer')
            ->selectRaw("CASE WHEN EXISTS (SELECT 1 FROM Cobro_POS x WHERE x.Id_Pedido = p.Id_Pedido) THEN 'Mostrador' ELSE 'Web' END as channel")
            ->whereIn('p.Estado', ['pagado', 'preparacion', 'enviado', 'entregado'])
            ->where('p.Fecha', '>=', $start->toDateTimeString())->where('p.Fecha', '<', $end->toDateTimeString())
            ->orderBy('p.Fecha')->orderBy('p.Id_Pedido')->get();
        foreach ($rows as $row) {
            $row->date = CarbonImmutable::parse($row->date, 'UTC')->setTimezone($timeZone)->toIso8601String();
            $row->total = (float) $row->total;
        }

        return response()->json(['sales' => $rows, 'total' => round($rows->sum('total'), 2)]);
    }
}
