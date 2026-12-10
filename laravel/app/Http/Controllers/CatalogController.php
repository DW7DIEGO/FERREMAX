<?php

namespace App\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class CatalogController
{
    public static function products()
    {
        return DB::table('Producto as p')
            ->join('Categoria as c', 'p.Id_Categoria', '=', 'c.Id_Categoria')
            ->join('Inventario as i', 'p.Id_Producto', '=', 'i.Id_Producto')
            ->select('p.*', 'c.Nombre as Categoria', 'i.Stock_Total');
    }

    public static function serialize(object $p): array
    {
        return [
            'id' => (int) $p->Id_Producto, 'name' => $p->Nombre, 'code' => $p->Codigo,
            'category' => $p->Categoria, 'subcategory' => $p->Subcategoria, 'brand' => $p->Marca,
            'price' => (float) $p->Precio, 'oldPrice' => $p->Precio_Anterior === null ? null : (float) $p->Precio_Anterior,
            'rating' => (float) $p->Calificacion, 'reviewCount' => (int) $p->Num_Resenas,
            'inStock' => (int) $p->Stock_Total, 'isNew' => (bool) $p->Es_Nuevo, 'isOnSale' => (bool) $p->En_Oferta,
            'image' => $p->Imagen, 'images' => json_decode($p->Imagenes ?? '', true) ?? ($p->Imagen ? [$p->Imagen] : []),
            'shortDescription' => $p->Descripcion_Corta, 'description' => $p->Descripcion,
        ];
    }

    public function index(Request $request)
    {
        $q = $request->query();
        $v = Validator::make($q, [
            'category' => 'nullable|string', 'brand' => 'nullable|string', 'search' => 'nullable|string',
            'max_price' => 'nullable|numeric', 'promo' => 'nullable|string', 'sort' => 'nullable|string',
        ]);
        abort_if($v->fails(), 400, $v->errors()->first());
        $query = self::products()->where('p.Estado_Publicacion', 'activo');
        if (! empty($q['category'])) {
            $query->where('c.Nombre', $q['category']);
        }
        if (! empty($q['brand'])) {
            $query->whereRaw('LOWER(p.Marca) = ?', [mb_strtolower($q['brand'])]);
        }
        if (isset($q['max_price']) && $q['max_price'] !== '') {
            $query->where('p.Precio', '<=', $q['max_price']);
        }
        if (! empty($q['search'])) {
            $search = '%'.mb_strtolower($q['search']).'%';
            $query->whereRaw('(LOWER(p.Nombre) LIKE ? OR LOWER(p.Descripcion_Corta) LIKE ?)', [$search, $search]);
        }
        if (in_array($q['promo'] ?? null, ['true', '1'], true)) {
            $query->where('p.En_Oferta', 1);
        }
        $order = [
            'price-low' => ['p.Precio', 'asc'], 'price-high' => ['p.Precio', 'desc'],
            'name-asc' => ['p.Nombre', 'asc'], 'name-desc' => ['p.Nombre', 'desc'],
        ][$q['sort'] ?? ''] ?? ['p.Id_Producto', 'asc'];

        return response()->json(['products' => $query->orderBy(...$order)->get()->map(self::serialize(...))]);
    }

    public function show(Request $request, int $id)
    {
        $product = self::products()->where('p.Estado_Publicacion', 'activo')->where('p.Id_Producto', $id)->first();
        abort_unless($product, 404, 'Producto no encontrado');
        $result = ['product' => self::serialize($product)];
        if ($request->boolean('details')) {
            $result['related'] = self::products()->where('p.Estado_Publicacion', 'activo')
                ->where('p.Id_Categoria', $product->Id_Categoria)->where('p.Id_Producto', '!=', $id)
                ->orderBy('p.Id_Producto')->limit(2)->get()->map(self::serialize(...));
            $result['settings'] = CheckoutController::rates();
        }

        return response()->json($result);
    }

    public function categories()
    {
        $categories = self::products()->where('p.Estado_Publicacion', 'activo')
            ->select('c.Nombre')->distinct()->orderBy('c.Nombre')->pluck('c.Nombre');

        return response()->json(['categories' => $categories]);
    }

    public function save(Request $request, ?int $id = null)
    {
        $admin = SessionController::user($request, true);
        $data = $request->all();
        foreach (['name', 'code', 'category'] as $field) {
            if (is_string($data[$field] ?? null)) {
                $data[$field] = trim($data[$field]);
            }
        }
        $v = Validator::make($data, [
            'name' => 'required|string|max:150', 'code' => 'required|string|max:50',
            'category' => 'required|string|max:50', 'price' => 'required|numeric|gte:0|max:9999999999',
            'oldPrice' => 'nullable|numeric|gte:0|max:9999999999', 'inStock' => 'sometimes|integer|min:0|max:2147483647',
            'brand' => 'nullable|string|max:100', 'subcategory' => 'nullable|string|max:100',
            'rating' => 'nullable|numeric|between:0,5', 'reviewCount' => 'nullable|integer|min:0|max:2147483647',
            'image' => 'nullable|string|max:255', 'images' => 'nullable|array', 'images.*' => 'string|max:255',
            'description' => 'nullable|string', 'shortDescription' => 'nullable|string|max:255',
            'isNew' => 'nullable|boolean', 'isOnSale' => 'nullable|boolean',
        ]);
        abort_if($v->fails(), 400, $v->errors()->first());
        $d = $v->validated();
        foreach (['price', 'oldPrice'] as $field) {
            abort_if(isset($d[$field]) && floor((float) $d[$field]) != (float) $d[$field], 400, 'El precio debe ser entero');
        }
        abort_if(isset($data['inStock']) && ! is_int($data['inStock']), 400, 'El stock debe ser entero');
        try {
            $product = DB::transaction(function () use ($d, $id, $admin) {
                // Match the lock used by the existing checkout during the transition.
                $store = CheckoutController::lockStore();

                $previous = $id === null ? null : DB::table('Inventario')->where('Id_Producto', $id)->lockForUpdate()->first();
                abort_if($id !== null && ! $previous, 404, 'Producto no encontrado');
                $category = mb_strtolower($d['category']);
                DB::table('Categoria')->updateOrInsert(['Nombre' => $category], ['Estado' => 'activo']);
                $values = [
                    'Id_Ferreteria' => $store->Id_Ferreteria,
                    'Id_Categoria' => DB::table('Categoria')->where('Nombre', $category)->value('Id_Categoria'),
                    'Nombre' => $d['name'], 'Codigo' => $d['code'], 'Precio' => $d['price'],
                    'Precio_Anterior' => $d['oldPrice'] ?? null, 'Marca' => $d['brand'] ?? null,
                    'Subcategoria' => $d['subcategory'] ?? null, 'Calificacion' => $d['rating'] ?? 0,
                    'Num_Resenas' => $d['reviewCount'] ?? 0, 'Es_Nuevo' => (int) ($d['isNew'] ?? false),
                    'En_Oferta' => (int) ($d['isOnSale'] ?? false), 'Imagen' => $d['image'] ?? null,
                    'Imagenes' => json_encode(($d['images'] ?? []) ?: (isset($d['image']) ? [$d['image']] : []), JSON_THROW_ON_ERROR),
                    'Descripcion_Corta' => $d['shortDescription'] ?? null, 'Descripcion' => $d['description'] ?? null,
                ];
                $stock = $d['inStock'] ?? 0;
                if ($id === null) {
                    $id = DB::table('Producto')->insertGetId($values + ['Estado_Publicacion' => 'activo']);
                    DB::table('Inventario')->insert(['Id_Producto' => $id, 'Stock_Total' => $stock]);
                } else {
                    DB::table('Producto')->where('Id_Producto', $id)->update($values);
                    DB::table('Inventario')->where('Id_Producto', $id)->update([
                        'Stock_Total' => $stock, 'Stock_Reservable' => min($stock, $previous->Stock_Reservable),
                        'Fecha_Actualizacion' => DB::raw('CURRENT_TIMESTAMP'),
                    ]);
                }
                $delta = $stock - ($previous->Stock_Total ?? 0);
                if ($delta !== 0) {
                    DB::table('Movimiento_Inventario')->insert([
                        'Id_Producto' => $id, 'Id_Usuario' => $admin->Id_Usuario,
                        'Tipo_Movimiento' => $delta > 0 ? 'entrada' : 'salida',
                        'Cantidad' => abs($delta), 'Motivo' => 'Ajuste administrativo',
                    ]);
                }
                $this->audit($admin->Id_Usuario, 'Guardar producto #'.$id, $id);

                return self::serialize(self::products()->where('p.Id_Producto', $id)->first());
            }, 3);
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') {
                abort(409, 'Código duplicado o datos de producto inválidos');
            }
            throw $e;
        }

        return response()->json(['product' => $product], $id === null ? 201 : 200);
    }

    public function adminIndex(Request $request)
    {
        SessionController::user($request, true);
        $products = self::products()->whereIn('p.Estado_Publicacion', ['activo', 'inactivo'])
            ->orderBy('p.Id_Producto')->get()->map(
                fn ($product) => self::serialize($product) + ['status' => $product->Estado_Publicacion]
            );

        return response()->json(['products' => $products]);
    }

    public function setStatus(Request $request, int $id)
    {
        $admin = SessionController::user($request, true);
        $status = $request->input('status');
        abort_unless(in_array($status, ['activo', 'inactivo'], true), 400, 'Estado inválido');
        DB::transaction(function () use ($id, $status, $admin) {
            CheckoutController::lockStore();
            $product = DB::table('Producto')->where('Id_Producto', $id);
            $current = $product->value('Estado_Publicacion');
            abort_unless(in_array($current, ['activo', 'inactivo'], true), 404, 'Producto no encontrado');
            if ($current !== $status) {
                $product->update(['Estado_Publicacion' => $status]);
                $this->audit($admin->Id_Usuario, 'Estado de producto #'.$id.': '.$status, $id);
            }
        }, 3);

        return response()->json(['id' => $id, 'status' => $status]);
    }

    public function destroy(Request $request, int $id)
    {
        $admin = SessionController::user($request, true);
        DB::transaction(function () use ($admin, $id) {
            CheckoutController::lockStore();
            $updated = DB::table('Producto')->where('Id_Producto', $id)->where('Estado_Publicacion', 'activo')
                ->update(['Estado_Publicacion' => 'inactivo']);
            abort_unless($updated, 404, 'Producto no encontrado');
            $this->audit($admin->Id_Usuario, 'Eliminar producto #'.$id, $id);
        }, 3);

        return response()->json(['message' => 'Producto eliminado']);
    }

    private function audit(int $user, string $action, int $id): void
    {
        DB::table('Bitacora')->insert([
            'Id_Usuario' => $user, 'Accion' => $action, 'Entidad_Afectada' => 'Producto', 'Id_Registro_Afectado' => $id,
        ]);
    }
}
