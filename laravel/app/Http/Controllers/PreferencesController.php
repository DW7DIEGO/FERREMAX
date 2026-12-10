<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class PreferencesController
{
    public function show(Request $request)
    {
        $uid = SessionController::user($request)->Id_Usuario;
        if (! DB::table('Preferencia_Usuario')->where('Id_Usuario', $uid)->exists()) {
            return response()->json(['preferences' => null]);
        }
        $cart = CatalogController::products()->join('Detalle_Carrito as dc', 'dc.Id_Producto', '=', 'p.Id_Producto')
            ->join('Carrito as ca', 'dc.Id_Carrito', '=', 'ca.Id_Carrito')->join('Cliente as cl', 'cl.Id_Cliente', '=', 'ca.Id_Cliente')
            ->where('cl.Id_Usuario', $uid)->where('ca.Estado', 'activo')->where('p.Estado_Publicacion', 'activo')
            ->addSelect('dc.Cantidad')->get()->map(fn ($p) => CatalogController::serialize($p) + ['quantity' => (int) $p->Cantidad]);
        $wishlist = DB::table('Favorito')->where('Id_Usuario', $uid)->orderBy('Id_Producto')->pluck('Id_Producto');

        return response()->json(['preferences' => compact('cart', 'wishlist')]);
    }

    public function update(Request $request)
    {
        $uid = SessionController::user($request)->Id_Usuario;
        $v = Validator::make($request->all(), [
            'cart' => 'present|array|list|max:1000', 'cart.*.id' => 'required|integer|min:1',
            'cart.*.quantity' => 'required|integer|between:1,1000',
            'wishlist' => 'present|array|list|max:1000', 'wishlist.*' => 'required|integer|min:1',
        ]);
        abort_if($v->fails(), 400, 'Preferencias inválidas');
        $d = $v->validated();
        $quantities = [];
        foreach ($d['cart'] as $line) {
            abort_unless(is_int($line['id']) && is_int($line['quantity']), 400, 'Carrito inválido');
            $quantities[$line['id']] = min(1000, ($quantities[$line['id']] ?? 0) + $line['quantity']);
        }
        foreach ($d['wishlist'] as $id) {
            abort_unless(is_int($id), 400, 'Favoritos inválidos');
        }
        DB::transaction(function () use ($uid, $d, $quantities) {
            CheckoutController::lockStore();
            $cart = CheckoutController::cart(CheckoutController::client($uid));
            DB::table('Detalle_Carrito')->where('Id_Carrito', $cart)->delete();
            $prices = DB::table('Producto')->whereIn('Id_Producto', array_keys($quantities))->where('Estado_Publicacion', 'activo')->pluck('Precio', 'Id_Producto');
            foreach ($prices as $id => $price) {
                DB::table('Detalle_Carrito')->insert(['Id_Carrito' => $cart, 'Id_Producto' => $id, 'Cantidad' => $quantities[$id], 'Precio_Unitario' => $price]);
            }
            DB::table('Favorito')->where('Id_Usuario', $uid)->delete();
            $favorites = DB::table('Producto')->whereIn('Id_Producto', $d['wishlist'])->pluck('Id_Producto');
            foreach ($favorites as $id) {
                DB::table('Favorito')->insert(['Id_Usuario' => $uid, 'Id_Producto' => $id]);
            }
            DB::table('Preferencia_Usuario')->insertOrIgnore(['Id_Usuario' => $uid]);
        }, 3);

        return response()->json(['saved' => true]);
    }
}
