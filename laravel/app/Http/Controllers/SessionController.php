<?php

namespace App\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

final class SessionController
{
    private const PASSWORD_RULE = ['required', 'string', 'min:15', 'max:1024', 'regex:/\p{Lu}/u', 'regex:/[0-9]/'];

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
            'email' => 'required|string|email:rfc|max:100', 'password' => self::PASSWORD_RULE], [
                'password.regex' => 'La contraseña debe incluir una mayúscula y un número.',
            ]);
        abort_if($v->fails(), 400, $v->errors()->first());
        $d = $v->validated();
        $type = $request->input('customerType', 'natural');
        abort_unless(in_array($type, ['natural', 'empresa'], true), 400, 'Tipo de cliente inv?lido');
        $delivery = null;
        if ($request->has('delivery')) {
            $values = $request->input('delivery');
            abort_unless(is_array($values), 400, 'Entrega invalida');
            if (is_string($values['phone'] ?? null)) {
                $values['phone'] = preg_replace('/[\s().-]+/', '', $values['phone']);
            }
            $deliveryValidator = Validator::make($values, [
                'phone' => ['required', 'string', 'regex:/^\+57(?:3[0-9]{9}|60[1-8][0-9]{7})$/D'],
                'address' => 'required|string|between:5,255', 'city' => 'required|string|between:2,100',
            ]);
            if ($deliveryValidator->fails()) {
                return response()->json(['error' => $deliveryValidator->errors()->first(),
                    'fields' => $deliveryValidator->errors()], 400);
            }
            $delivery = $deliveryValidator->validated();
            abort_if(trim($delivery['address']) === '' || trim($delivery['city']) === '', 400, 'Completa direccion y ciudad');
        }
        $company = [];
        if ($type === 'empresa') {
            $company = $this->companyData($request);
        }
        try {
            DB::transaction(function () use ($d, $type, $company, $delivery) {
                DB::table('Rol')->insertOrIgnore(['Nombre_Rol' => 'cliente']);
                $uid = DB::table('Usuario')->insertGetId([
                    'Nombre_Usuario' => 'cliente_'.bin2hex(random_bytes(16)),
                    'Correo' => mb_strtolower($d['email']), 'Nombre' => trim($d['name']),
                    'Password_Hash' => $this->passwordHash($d['password']), 'Estado' => 'activo',
                    'Id_Rol' => DB::table('Rol')->where('Nombre_Rol', 'cliente')->value('Id_Rol'),
                ]);
                DB::table('Cliente')->insert(['Id_Usuario' => $uid]);
                if ($delivery !== null) {
                    DB::table('Usuario')->where('Id_Usuario', $uid)->update(['N_Telefono' => $delivery['phone']]);
                    DB::table('Direccion')->insert([
                        'Id_Cliente' => DB::table('Cliente')->where('Id_Usuario', $uid)->value('Id_Cliente'),
                        'Direccion' => trim($delivery['address']), 'Ciudad' => trim($delivery['city']), 'Principal' => 1,
                    ]);
                }
                if ($type === 'empresa') {
                    DB::table('Perfil_Cliente')->insert([
                        'Id_Usuario' => $uid, 'Tipo' => $type, 'Razon_Social' => trim($company['companyName']),
                        'NIT' => $company['nit'], 'Direccion_Comercial' => $company['businessAddress'] ?? null,
                    ]);
                }
            });
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') {
                abort(409, 'El correo o el nombre de usuario ya está registrado');
            }
            throw $e;
        }

        return response()->json(['message' => 'Registro exitoso'], 201);
    }

    private function companyData(Request $request): array
    {
        $companyValidator = Validator::make($request->all(), [
            'companyName' => 'required|string|max:150',
            'nit' => ['required', 'string', 'regex:/^[0-9]{6,15}-[0-9]$/D'],
            'businessAddress' => 'nullable|string|max:255',
        ]);
        abort_if($companyValidator->fails(), 400, $companyValidator->errors()->first());
        $company = $companyValidator->validated();
        [$digits, $check] = explode('-', $company['nit']);
        $weights = [71, 67, 59, 53, 47, 43, 41, 37, 29, 23, 19, 17, 13, 7, 3];
        $digits = str_pad($digits, 15, '0', STR_PAD_LEFT);
        $sum = 0;
        foreach ($weights as $index => $weight) {
            $sum += ((int) $digits[$index]) * $weight;
        }
        $remainder = $sum % 11;
        abort_unless((int) $check === ($remainder > 1 ? 11 - $remainder : $remainder), 400, 'D?gito de verificaci?n del NIT inv?lido');
        abort_if(trim($company['companyName']) === '', 400, 'Escribe la razon social');

        return $company;
    }

    public function business(Request $request)
    {
        $user = self::user($request);
        $profile = DB::table('Perfil_Cliente')->where('Id_Usuario', $user->Id_Usuario)->first();

        return response()->json(['business' => $profile ? [
            'customerType' => $profile->Tipo, 'companyName' => $profile->Razon_Social,
            'nit' => $profile->NIT, 'businessAddress' => $profile->Direccion_Comercial,
        ] : ['customerType' => 'natural', 'companyName' => '', 'nit' => '', 'businessAddress' => '']]);
    }

    public function updateBusiness(Request $request)
    {
        $user = self::user($request);
        $type = $request->input('customerType');
        abort_unless(in_array($type, ['natural', 'empresa'], true), 400, 'Tipo de cliente invalido');
        $company = $type === 'empresa' ? $this->companyData($request) : [];
        DB::table('Perfil_Cliente')->updateOrInsert(['Id_Usuario' => $user->Id_Usuario], [
            'Tipo' => $type, 'Razon_Social' => $company ? trim($company['companyName']) : null,
            'NIT' => $company['nit'] ?? null, 'Direccion_Comercial' => $company['businessAddress'] ?? null,
        ]);

        return $this->business($request);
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
        if (! $user || ! $this->validPassword($d['password'], $user->Password_Hash)) {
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
            if (! str_starts_with($user->Password_Hash, 'pbkdf2_sha256$')) {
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

    public function updateProfile(Request $request)
    {
        $user = self::user($request);
        $name = $request->input('name');
        abort_unless(is_string($name) && trim($name) !== '' && mb_strlen(trim($name)) <= 100, 400, 'Escribe un nombre de hasta 100 caracteres.');
        $user->Nombre = trim($name);
        DB::table('Usuario')->where('Id_Usuario', $user->Id_Usuario)->update(['Nombre' => $user->Nombre]);

        return response()->json(['user' => $this->serialize($user)]);
    }

    public function changePassword(Request $request)
    {
        $user = self::user($request);
        $validator = Validator::make($request->all(), [
            'currentPassword' => 'required|string|max:1024',
            'password' => self::PASSWORD_RULE,
        ], ['password.regex' => 'La contraseña debe incluir una mayúscula y un número.']);
        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->first(), 'fields' => $validator->errors()], 400);
        }
        $data = $validator->validated();
        abort_unless($this->validPassword($data['currentPassword'], $user->Password_Hash), 400, 'La contraseña actual no coincide');
        $hash = $this->passwordHash($data['password']);
        DB::transaction(function () use ($user, $hash, $request) {
            $updated = DB::table('Usuario')->where('Id_Usuario', $user->Id_Usuario)
                ->where('Password_Hash', $user->Password_Hash)->update(['Password_Hash' => $hash]);
            abort_unless($updated === 1, 409, 'La contraseña cambió. Vuelve a iniciar sesión.');
            DB::table('Sesion')->where('Id_Usuario', $user->Id_Usuario)
                ->where('Token_Hash', '!=', hash('sha256', trim($request->bearerToken())))->delete();
        });

        return response()->json(['message' => 'Contraseña actualizada']);
    }

    public function delivery(Request $request)
    {
        $user = self::user($request);
        $address = DB::table('Direccion as d')->join('Cliente as c', 'c.Id_Cliente', '=', 'd.Id_Cliente')
            ->where('c.Id_Usuario', $user->Id_Usuario)->where('d.Principal', 1)
            ->orderByDesc('d.Id_Direccion')->first(['d.Direccion as address', 'd.Ciudad as city', 'd.Barrio as neighborhood', 'd.Referencia as reference']);

        return response()->json(['delivery' => $address, 'phone' => DB::table('Usuario')->where('Id_Usuario', $user->Id_Usuario)->value('N_Telefono')]);
    }

    public function saveDelivery(Request $request)
    {
        $user = self::user($request);
        $data = $request->all();
        if (is_string($data['phone'] ?? null)) {
            $data['phone'] = preg_replace('/[\s().-]+/', '', $data['phone']);
        }
        $validator = Validator::make($data, [
            'phone' => ['required', 'string', 'regex:/^\+57(?:3[0-9]{9}|60[1-8][0-9]{7})$/D'],
            'address' => 'required|string|max:255', 'city' => 'required|string|max:100',
            'neighborhood' => 'nullable|string|max:100', 'reference' => 'nullable|string|max:1000',
        ], ['phone.regex' => 'Ingresa un celular o fijo colombiano válido con +57.']);
        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->first(), 'fields' => $validator->errors()], 400);
        }
        $data = $validator->validated();
        abort_if(trim($data['address']) === '' || trim($data['city']) === '', 400, 'Completa dirección y ciudad');
        DB::transaction(function () use ($user, $data) {
            DB::table('Usuario')->where('Id_Usuario', $user->Id_Usuario)->lockForUpdate()->first();
            $client = CheckoutController::client($user->Id_Usuario);
            DB::table('Direccion')->where('Id_Cliente', $client)->where('Principal', 1)->update(['Principal' => 0]);
            DB::table('Direccion')->insert([
                'Id_Cliente' => $client, 'Direccion' => trim($data['address']), 'Ciudad' => trim($data['city']),
                'Barrio' => $data['neighborhood'] ?? null, 'Referencia' => $data['reference'] ?? null, 'Principal' => 1,
            ]);
            DB::table('Usuario')->where('Id_Usuario', $user->Id_Usuario)->update(['N_Telefono' => $data['phone']]);
        });

        return $this->delivery($request);
    }

    public function logout(Request $request)
    {
        if ($token = $request->bearerToken()) {
            DB::table('Sesion')->where('Token_Hash', hash('sha256', trim($token)))->delete();
        }

        return response()->json(['message' => 'Sesión cerrada']);
    }
}
