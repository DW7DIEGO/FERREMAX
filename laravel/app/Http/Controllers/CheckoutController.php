<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class CheckoutController
{
    public static function lockStore(): object
    {
        $store = DB::table('Ferreteria')->orderBy('Id_Ferreteria')->lockForUpdate()->first();
        abort_unless($store, 409, 'Ferretería sin configurar');

        return $store;
    }

    public static function rates(): array
    {
        $defaults = ['standard' => 20000, 'express' => 40000, 'freeFrom' => 200000];
        $saved = DB::table('Configuracion')->whereIn('clave', array_keys($defaults))->pluck('valor', 'clave');

        return array_replace($defaults, $saved->map(fn ($value) => (int) $value)->all());
    }

    public static function client(int $uid): int
    {
        DB::table('Cliente')->insertOrIgnore(['Id_Usuario' => $uid]);

        return DB::table('Cliente')->where('Id_Usuario', $uid)->value('Id_Cliente');
    }

    public static function cart(int $client): int
    {
        DB::table('Carrito')->insertOrIgnore(['Id_Cliente' => $client, 'Estado' => 'activo']);

        return DB::table('Carrito')->where('Id_Cliente', $client)->where('Estado', 'activo')->value('Id_Carrito');
    }

    public static function sale(int $order, int $uid, string|float $total, float $tax = 0): int
    {
        $existing = DB::table('Venta')->where('Id_Pedido', $order)->value('Id_Venta');
        if ($existing !== null) {
            return $existing;
        }
        $sale = DB::table('Venta')->insertGetId([
            'Id_Pedido' => $order, 'Id_Usuario' => $uid, 'Total' => $total,
            'Estado' => 'confirmada', 'Impuesto' => $tax,
        ]);
        if ($total > 0) {
            DB::table('Pago')->insert([
                'Id_Venta' => $sale, 'Metodo_Pago' => 'manual', 'Monto' => $total,
                'Estado' => 'confirmado', 'Referencia' => 'Confirmacion administrativa',
                'Fecha_Pago' => DB::raw('CURRENT_TIMESTAMP'),
            ]);
        }

        return $sale;
    }

    public function web(Request $request)
    {
        return $this->place($request, false);
    }

    public function pos(Request $request)
    {
        return $this->place($request, true);
    }

    private function place(Request $request, bool $pos)
    {
        $user = SessionController::user($request, $pos);
        $uid = $user->Id_Usuario;
        $data = $request->all();
        $rules = [
            'items' => 'required|array|list|min:1|max:1000',
            'items.*.product_id' => 'required|integer|min:1',
            'items.*.quantity' => 'required|integer|between:1,1000',
        ];
        if ($pos) {
            $rules += [
                'requestId' => 'required|regex:/^[a-f0-9-]{36}$/D', 'customer' => 'required|integer|min:1',
                'taxRate' => 'sometimes|numeric|between:0,100', 'expectedTotal' => 'required|numeric|min:0',
            ];
        } else {
            $data['address'] = is_string($data['address'] ?? null) ? trim($data['address']) : null;
            $data['city'] = is_string($data['city'] ?? null) ? trim($data['city']) : null;
            $rules += ['requestId' => 'sometimes|uuid', 'address' => 'required|string|between:5,255', 'city' => 'required|string|between:2,100',
                'phone' => 'required|regex:/^[+0-9 ()-]{7,25}$/D', 'shipping' => 'sometimes|in:standard,express,free'];
        }
        $v = Validator::make($data, $rules);
        abort_if($v->fails(), 400, $v->errors()->first());
        if (! $pos) {
            $cities = config('ferremax.delivery_cities', []);
            abort_if($cities && ! in_array(mb_strtolower($data['city']), array_map('mb_strtolower', $cities), true), 400, 'Ciudad fuera de la cobertura configurada');
        }
        $quantities = [];
        foreach ($data['items'] as $item) {
            $id = $item['product_id'];
            $quantity = $item['quantity'];
            abort_unless(is_int($id) && is_int($quantity), 400, 'Producto o cantidad inválidos');
            $quantities[$id] = ($quantities[$id] ?? 0) + $quantity;
            abort_if($quantities[$id] > 1000, 400, 'Cantidad inválida');
        }
        $fingerprint = null;
        if ($pos) {
            abort_unless(is_int($data['customer']) && $this->isNumber($data['taxRate'] ?? 0) &&
                $this->isNumber($data['expectedTotal']), 400, 'Cliente o importe inválido');
            // Use the existing ticket signature format so retries survive the migration.
            $fingerprint = hash('sha256', $this->canonicalJson(json_decode($request->getContent(), false, 512, JSON_THROW_ON_ERROR)));
        }
        [$order, $code] = DB::transaction(function () use ($uid, $pos, $data, $quantities, $fingerprint) {
            self::lockStore();
            if (! $pos && isset($data['requestId'])) {
                $signature = hash('sha256', json_encode([$quantities, $data['address'], $data['city'], $data['phone'], $data['shipping'] ?? 'standard']));
                $existing = DB::table('Checkout_Web as x')->join('Pedido as p', 'p.Id_Pedido', '=', 'x.Id_Pedido')
                    ->where('x.Clave', $data['requestId'])->first();
                if ($existing) {
                    abort_unless((int) $existing->Id_Usuario === (int) $uid && hash_equals($existing->Huella, $signature), 409, 'La solicitud ya existe con otros datos');

                    return [['id' => $existing->Id_Pedido, 'total' => $existing->Total, 'status' => $existing->Estado], 200];
                }
            }
            if ($pos) {
                $existing = DB::table('Cobro_POS as x')->join('Pedido as p', 'p.Id_Pedido', '=', 'x.Id_Pedido')
                    ->where('x.Clave', $data['requestId'])->where('x.Id_Usuario', $uid)
                    ->first(['x.Huella', 'p.Id_Pedido as id', 'p.Total as total', 'p.Estado as status']);
                if ($existing) {
                    abort_unless(hash_equals($existing->Huella, $fingerprint), 409, 'El ticket ya fue registrado con otro contenido');
                    unset($existing->Huella);
                    $existing->total = (float) $existing->total;

                    return [$existing, 200];
                }
                $active = DB::table('Usuario as u')->join('Rol as r', 'r.Id_Rol', '=', 'u.Id_Rol')
                    ->where('u.Id_Usuario', $data['customer'])->where('u.Estado', 'activo')->where('r.Nombre_Rol', 'cliente')->exists();
                abort_unless($active, 400, 'Selecciona un cliente activo');
            }

            $products = DB::table('Producto as p')->join('Inventario as i', 'i.Id_Producto', '=', 'p.Id_Producto')
                ->whereIn('p.Id_Producto', array_keys($quantities))->where('p.Estado_Publicacion', 'activo')
                ->get(['p.Id_Producto', 'p.Nombre', 'p.Precio', 'i.Stock_Total', 'i.Stock_Reservable'])->keyBy('Id_Producto');
            $subtotal = 0;
            foreach ($quantities as $id => $qty) {
                $product = $products->get($id);
                abort_unless($product, 404, 'Producto no encontrado');
                abort_if($product->Stock_Total < $qty, 409, 'Stock insuficiente para '.$product->Nombre);
                $subtotal += (int) round((float) $product->Precio * 100) * $qty;
            }

            $client = self::client($pos ? $data['customer'] : $uid);
            $status = $pos ? 'entregado' : 'pendiente';
            $cart = null;
            $values = ['Id_Cliente' => $client, 'Estado' => $status];
            if ($pos) {
                $tax = (int) round($subtotal * ($data['taxRate'] ?? 0) / 100);
                $total = ($subtotal + $tax) / 100;
                abort_if($data['expectedTotal'] != $total, 409, 'El precio cambió. Revisa el ticket antes de cobrar.');
                $method = 'mostrador';
                $shipping = 0;
            } else {
                $rates = self::rates();
                $method = $data['shipping'] ?? 'standard';
                $free = $subtotal >= $rates['freeFrom'] * 100;
                abort_if($method === 'free' && ! $free, 400, 'El pedido no alcanza el mínimo para envío gratis');
                $shipping = $free ? 0 : $rates[$method];
                $total = $subtotal / 100 + $shipping;
                $cart = self::cart($client);
                DB::table('Detalle_Carrito')->where('Id_Carrito', $cart)->delete();
                $values += [
                    'Id_Carrito' => $cart, 'Telefono_Contacto' => $data['phone'],
                    'Id_Direccion' => DB::table('Direccion')->insertGetId([
                        'Id_Cliente' => $client, 'Direccion' => $data['address'], 'Ciudad' => $data['city'],
                    ]),
                ];
            }
            $oid = DB::table('Pedido')->insertGetId($values + ['Total' => $total]);
            if (! $pos && isset($data['requestId'])) {
                DB::table('Checkout_Web')->insert([
                    'Clave' => $data['requestId'], 'Id_Usuario' => $uid, 'Id_Pedido' => $oid,
                    'Huella' => $signature, 'Expira_En' => now('UTC')->addMinutes(20)->format('Y-m-d H:i:s'),
                    'Liberado' => false,
                ]);
            }
            DB::table('Envio')->insert(['Id_Pedido' => $oid, 'Metodo' => $method, 'Tarifa' => $shipping, 'Estado' => $status]);
            foreach ($quantities as $id => $qty) {
                $product = $products[$id];
                $line = ['Id_Producto' => $id, 'Cantidad' => $qty, 'Precio_Unitario' => $product->Precio];
                DB::table('Detalle_Pedido')->insert($line + ['Id_Pedido' => $oid, 'Nombre_Producto' => $product->Nombre]);
                if ($cart !== null) {
                    DB::table('Detalle_Carrito')->insert($line + ['Id_Carrito' => $cart]);
                }
                $stock = $product->Stock_Total - $qty;
                DB::table('Inventario')->where('Id_Producto', $id)->update([
                    'Stock_Total' => $stock, 'Stock_Reservable' => min($product->Stock_Reservable, $stock),
                    'Fecha_Actualizacion' => DB::raw('CURRENT_TIMESTAMP'),
                ]);
                DB::table('Movimiento_Inventario')->insert(['Id_Producto' => $id, 'Id_Usuario' => $uid,
                    'Id_Pedido' => $oid, 'Tipo_Movimiento' => 'salida', 'Cantidad' => $qty, 'Motivo' => $pos ? 'Mostrador' : 'Pedido web']);
            }
            if ($cart !== null) {
                DB::table('Carrito')->where('Id_Carrito', $cart)->update(['Estado' => 'convertido']);
            }
            if ($pos) {
                $sale = self::sale($oid, $uid, $total, $tax / 100);
                DB::table('Cobro_POS')->insert(['Clave' => $data['requestId'], 'Id_Usuario' => $uid, 'Huella' => $fingerprint, 'Id_Pedido' => $oid]);
                StoreAdminController::audit($uid, 'Venta en mostrador', 'Venta', $sale);
            }
            DB::table('Historial_Pedido')->insert([
                'Id_Pedido' => $oid, 'Id_Usuario' => $uid, 'Estado_Nuevo' => $status,
                'Motivo' => $pos ? 'Venta en mostrador' : 'Pedido creado en la web',
            ]);

            return [['id' => $oid, 'total' => $total, 'status' => $status], 201];
        }, 3);

        return response()->json(['order' => $order], $code);
    }

    private function isNumber(mixed $value): bool
    {
        return is_int($value) || is_float($value);
    }

    private function canonicalJson(mixed $value): string
    {
        if (is_object($value)) {
            $fields = get_object_vars($value);
            ksort($fields, SORT_STRING);
            $pairs = [];
            foreach ($fields as $key => $item) {
                $pairs[] = $this->canonicalJson((string) $key).': '.$this->canonicalJson($item);
            }

            return '{'.implode(', ', $pairs).'}';
        }
        if (is_array($value)) {
            return '['.implode(', ', array_map($this->canonicalJson(...), $value)).']';
        }

        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }
}
