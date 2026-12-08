<?php

namespace App\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

final class SessionController
{
    private static function users()
    {
        return DB::table('Usuario as u')->join('Rol as r', 'u.Id_Rol', '=', 'r.Id_Rol')
            ->select('u.Id_Usuario', 'u.Nombre', 'u.Correo', 'u.Password_Hash', 'r.Nombre_Rol')
            ->where('u.Estado', 'activo');
    }

    public static function user(Request $request, bool $admin = false): object
    {
        $token = $request->bearerToken();
        abort_unless($token, 401, 'Debes iniciar sesión');
        $user = self::users()->join('Sesion as s', 's.Id_Usuario', '=', 'u.Id_Usuario')
            ->where('s.Token_Hash', hash('sha256', trim($token)))
            ->where('s.Expira_En', '>', gmdate('Y-m-d H:i:s'))->first();
        abort_unless($user, 401, 'Debes iniciar sesión');
        abort_if($admin && $user->Nombre_Rol !== 'admin', 403, 'No tienes permisos para esta acción');
        return $user;
    }

    private function serialize(object $u): array
    {
        return ['id' => (int) $u->Id_Usuario, 'name' => $u->Nombre, 'email' => $u->Correo,
            'role' => $u->Nombre_Rol, 'isAdmin' => $u->Nombre_Rol === 'admin'];
    }

    private function passwordHash(string $password): string
    {
        $salt = random_bytes(16);
        return 'pbkdf2_sha256$600000$'.bin2hex($salt).'$'.hash_pbkdf2('sha256', $password, $salt, 600000, 64);
    }

    private function validPassword(string $password, string $stored): bool
    {
        if (preg_match('/^pbkdf2_sha256\$([1-9]\d{0,6})\$([a-f0-9]{32})\$([a-f0-9]{64})$/D', $stored, $parts)) {
            return hash_equals($parts[3], hash_pbkdf2('sha256', $password, hex2bin($parts[2]), (int) $parts[1], 64));
        }
        return hash_equals($stored, hash('sha256', $password));
    }

    public function register(Request $request)
    {
        $v = Validator::make($request->all(), ['name' => 'required|string|max:100',
            'email' => 'required|string|email:rfc|max:100', 'password' => 'required|string|min:8|max:1024']);
        abort_if($v->fails(), 400, $v->errors()->first());
        $d = $v->validated();
        try {
            DB::transaction(function () use ($d) {
                DB::table('Rol')->insertOrIgnore(['Nombre_Rol' => 'cliente']);
                $uid = DB::table('Usuario')->insertGetId([
                    'Nombre_Usuario' => 'cliente_'.bin2hex(random_bytes(16)),
                    'Correo' => mb_strtolower($d['email']), 'Nombre' => trim($d['name']),
                    'Password_Hash' => $this->passwordHash($d['password']), 'Estado' => 'activo',
                    'Id_Rol' => DB::table('Rol')->where('Nombre_Rol', 'cliente')->value('Id_Rol'),
                ]);
                DB::table('Cliente')->insert(['Id_Usuario' => $uid]);
            });
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') {
                abort(409, 'El correo o el nombre de usuario ya está registrado');
            }
            throw $e;
        }
        return response()->json(['message' => 'Registro exitoso'], 201);
    }

    public function login(Request $request)
    {
        $v = Validator::make($request->all(), ['email' => 'required|string|max:100', 'password' => 'required|string|max:1024']);
        abort_if($v->fails(), 400, $v->errors()->first());
        $d = $v->validated();
        $email = mb_strtolower(trim($d['email']));
        $rateKey = 'login:'.hash('sha256', $request->ip().'|'.$email);
        abort_if(RateLimiter::tooManyAttempts($rateKey, 5), 429, 'Demasiados intentos. Intenta de nuevo en unos minutos');
        $user = self::users()->where('u.Correo', $email)->first();
        if (!$user || !$this->validPassword($d['password'], $user->Password_Hash)) {
            RateLimiter::hit($rateKey, 900);
            abort(401, 'Credenciales inválidas');
        }
        RateLimiter::clear($rateKey);
        $token = bin2hex(random_bytes(32));
        $expires = now('UTC')->addHours((int) config('ferremax.session_hours'));
        DB::transaction(function () use ($user, $d, $token, $expires) {
            DB::table('Sesion')->where('Expira_En', '<=', gmdate('Y-m-d H:i:s'))->delete();
            DB::table('Sesion')->insert(['Token_Hash' => hash('sha256', $token),
                'Id_Usuario' => $user->Id_Usuario, 'Expira_En' => $expires->format('Y-m-d H:i:s')]);
            $account = DB::table('Usuario')->where('Id_Usuario', $user->Id_Usuario);
            $account->update(['Ultimo_Acceso' => DB::raw('CURRENT_TIMESTAMP')]);
            if (!str_starts_with($user->Password_Hash, 'pbkdf2_sha256$')) {
                $account->where('Password_Hash', $user->Password_Hash)
                    ->update(['Password_Hash' => $this->passwordHash($d['password'])]);
            }
        });
        return response()->json(['user' => $this->serialize($user), 'token' => $token, 'expiresAt' => $expires->toIso8601String()]);
    }

    public function me(Request $request)
    {
        return response()->json(['user' => $this->serialize(self::user($request))]);
    }

    public function logout(Request $request)
    {
        if ($token = $request->bearerToken()) {
            DB::table('Sesion')->where('Token_Hash', hash('sha256', trim($token)))->delete();
        }
        return response()->json(['message' => 'Sesión cerrada']);
    }
}
