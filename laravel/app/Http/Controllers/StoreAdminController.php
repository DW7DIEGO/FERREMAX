<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class StoreAdminController
{
    public static function audit(int $uid, string $action, string $entity, ?int $id = null): void
    {
        DB::table('Bitacora')->insert([
            'Id_Usuario' => $uid, 'Accion' => $action, 'Entidad_Afectada' => $entity, 'Id_Registro_Afectado' => $id,
        ]);
    }

    public function store(Request $request)
    {
        $admin = SessionController::user($request, true);
        $columns = ['name' => 'Nombre', 'nit' => 'NIT', 'phone' => 'Telefono', 'address' => 'Direccion',
            'city' => 'Ciudad', 'description' => 'Descripcion'];
        if ($request->isMethod('PUT')) {
            // Use the raw JSON so empty strings stay distinguishable from omitted fields.
            $d = json_decode($request->getContent(), true) ?? [];
            $v = Validator::make($d, ['name' => 'required|string|max:150',
                'nit' => 'present|string|max:30', 'phone' => 'present|string|max:30',
                'address' => 'present|string|max:255', 'city' => 'present|string|max:100',
                'description' => 'present|string|max:2000']);
            abort_if($v->fails(), 400, $v->errors()->first());
            DB::transaction(function () use ($columns, $d, $admin) {
                $id = CheckoutController::lockStore()->Id_Ferreteria;
                $values = [];
                foreach ($columns as $key => $column) {
                    abort_unless(is_string($d[$key]), 400, 'Datos de ferretería inválidos');
                    $values[$column] = trim($d[$key]);
                }
                DB::table('Ferreteria')->where('Id_Ferreteria', $id)->update($values);
                self::audit($admin->Id_Usuario, 'Actualizar datos de la ferretería', 'Ferreteria', $id);
            }, 3);
        }
        $record = DB::table('Ferreteria')->orderBy('Id_Ferreteria')->first();
        abort_unless($record, 409, 'Ferretería sin configurar');
        $store = [];
        foreach ($columns as $key => $column) {
            $store[$key] = $record->$column ?? '';
        }

        return response()->json(['store' => $store]);
    }

    public function settings(Request $request)
    {
        $admin = SessionController::user($request, true);
        $rows = [];
        foreach (array_keys(CheckoutController::rates()) as $key) {
            $value = $request->input($key);
            abort_unless(is_int($value) && $value >= 0 && $value <= 10000000, 400, 'Tarifas inválidas');
            $rows[] = ['clave' => $key, 'valor' => (string) $value];
        }
        DB::transaction(function () use ($rows, $admin) {
            DB::table('Configuracion')->upsert($rows, ['clave'], ['valor']);
            self::audit($admin->Id_Usuario, 'Actualizar tarifas de envío', 'Configuracion');
        }, 3);

        return response()->json(['settings' => CheckoutController::rates()]);
    }

    public function renameCategory(Request $request)
    {
        $admin = SessionController::user($request, true);
        $v = Validator::make($request->all(), ['old' => 'required|string|max:50', 'name' => 'required|string|max:50']);
        abort_if($v->fails(), 400, $v->errors()->first());
        $d = $v->validated();
        DB::transaction(function () use ($d, $admin) {
            CheckoutController::lockStore();
            $old = trim($d['old']);
            $new = mb_strtolower(trim($d['name']));
            $from = DB::table('Categoria')->where('Nombre', $old)->value('Id_Categoria');
            abort_unless($from, 404, 'Categoría no encontrada');
            DB::table('Categoria')->updateOrInsert(['Nombre' => $new], ['Estado' => 'activo']);
            $to = DB::table('Categoria')->where('Nombre', $new)->value('Id_Categoria');
            if ($from !== $to) {
                DB::table('Producto')->where('Id_Categoria', $from)->update(['Id_Categoria' => $to]);
                DB::table('Categoria')->where('Id_Categoria', $from)->update(['Estado' => 'inactivo']);
            }
            self::audit($admin->Id_Usuario, 'Renombrar categoría: '.$old.' -> '.$new, 'Categoria', $to);
        }, 3);

        return response()->json(['saved' => true]);
    }

    public function activity(Request $request)
    {
        SessionController::user($request, true);
        $rows = DB::table('Bitacora as b')->join('Usuario as u', 'u.Id_Usuario', '=', 'b.Id_Usuario')
            ->orderByDesc('b.Id_Bitacora')->limit(100)
            ->get(['b.Id_Bitacora as id', 'b.Accion as accion', 'b.Fecha_Hora as fecha', 'u.Correo as email']);

        return response()->json(['activity' => $rows]);
    }

    public function customers(Request $request)
    {
        SessionController::user($request, true);
        $users = DB::table('Usuario as u')->join('Rol as r', 'u.Id_Rol', '=', 'r.Id_Rol')->orderByDesc('u.Id_Usuario')
            ->get(['u.Id_Usuario as id', 'u.Nombre as name', 'u.Correo as email', 'r.Nombre_Rol as role',
                'u.Estado', 'u.Fecha_Creacion as createdAt', 'u.Ultimo_Acceso as lastAccess']);
        foreach ($users as $user) {
            $user->active = $user->Estado === 'activo';
            unset($user->Estado);
        }

        return response()->json(['customers' => $users]);
    }
}
