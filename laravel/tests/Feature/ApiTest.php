<?php

namespace Tests\Feature;

use App\Http\Controllers\ReservationExpiry;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ApiTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        // Keep local credentials out of the test environment.
        $app->useEnvironmentPath(__DIR__);
        $app->loadEnvironmentFrom('.env.testing');
        $app->make(Kernel::class)->bootstrap();
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite', [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('session.driver', 'array');

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::unprepared(file_get_contents(__DIR__.'/../../../database/schema.sql'));
        $migration = require __DIR__.'/../../database/migrations/2026_12_08_000001_create_customer_profiles.php';
        $migration->up();
        $tracking = require __DIR__.'/../../database/migrations/2026_12_08_000002_checkout_tracking.php';
        $tracking->up();
        $notifications = require __DIR__.'/../../database/migrations/2026_12_08_000003_order_notifications.php';
        $notifications->up();
        $transaction = require __DIR__.'/../../database/migrations/2026_12_08_000004_payment_transaction.php';
        $transaction->up();
    }

    public function test_registration_login_and_logout_revoke_session(): void
    {
        $credentials = ['email' => 'cliente@example.test', 'password' => 'Una prueba larga 123'];
        $this->postJson('/api/register', ['name' => 'Cliente Prueba'] + $credentials)->assertCreated();
        $this->postJson('/api/register', ['name' => 'Duplicado'] + $credentials)->assertStatus(409);
        $this->postJson('/api/login', array_replace($credentials, ['password' => 'incorrecta']))->assertUnauthorized();
        $login = $this->postJson('/api/login', $credentials)->assertOk()->assertJsonPath('user.isAdmin', false);
        $token = $login->json('token');
        $headers = ['Authorization' => 'Bearer '.$token];
        $this->getJson('/api/me', $headers)->assertOk()->assertJsonPath('user.email', $credentials['email']);
        $this->getJson('/api/admin/stats', $headers)->assertForbidden();
        $this->getJson('/api/me/business', $headers)->assertOk()->assertJsonPath('business.customerType', 'natural');
        $business = ['customerType' => 'empresa', 'companyName' => 'Ferreteria prueba',
            'nit' => '900123456-8', 'businessAddress' => 'Local comercial 12', 'Id_Usuario' => 999, 'role' => 'admin'];
        $this->putJson('/api/me/business', array_replace($business, ['nit' => '900123456-0']), $headers)->assertStatus(400);
        $this->putJson('/api/me/business', $business, $headers)->assertOk()->assertJsonPath('business.companyName', 'Ferreteria prueba');
        $this->assertEquals(1, DB::table('Perfil_Cliente')->count());
        $this->assertEquals($login->json('user.id'), DB::table('Perfil_Cliente')->value('Id_Usuario'));
        $this->getJson('/api/me', $headers)->assertOk()->assertJsonPath('user.isAdmin', false);
        $this->putJson('/api/me/business', $business)->assertUnauthorized();
        $this->getJson('/api/me/business')->assertUnauthorized();
        $this->putJson('/api/me', ['name' => 'Perfil actualizado', 'role' => 'admin', 'email' => 'otro@example.test'], $headers)
            ->assertOk()->assertJsonPath('user.name', 'Perfil actualizado')
            ->assertJsonPath('user.email', $credentials['email'])->assertJsonPath('user.isAdmin', false);
        $this->getJson('/api/me', $headers)->assertOk()->assertJsonPath('user.name', 'Perfil actualizado');
        $this->putJson('/api/me', ['name' => ' '], $headers)->assertStatus(400);
        $this->putJson('/api/me', ['name' => 'Sin permiso'])->assertUnauthorized();
        $this->putJson('/api/me/password', ['currentPassword' => 'incorrecta', 'password' => 'Otra clave larga 456'], $headers)->assertStatus(400);
        $this->putJson('/api/me/password', ['currentPassword' => $credentials['password'], 'password' => 'Otra clave larga 456'], $headers)->assertOk();
        $this->postJson('/api/login', $credentials)->assertUnauthorized();
        $this->postJson('/api/login', array_replace($credentials, ['password' => 'Otra clave larga 456']))->assertOk();
        $this->postJson('/api/logout', [], $headers)->assertOk();
        $this->getJson('/api/me', $headers)->assertUnauthorized();
    }

    public function test_company_registration_keeps_customer_role(): void
    {
        $data = ['name' => 'Contacto empresa', 'email' => 'empresa@example.test',
            'password' => 'Una contrase?a larga 123', 'customerType' => 'empresa',
            'delivery' => ['phone' => '+57 300 123 4567', 'address' => 'Calle prueba 123', 'city' => 'Bogota'],
            'companyName' => 'Empresa de prueba', 'nit' => '900123456-8', 'role' => 'admin'];
        $this->postJson('/api/register', array_replace($data, ['nit' => '900123456-0']))->assertStatus(400);
        $this->postJson('/api/register', $data)->assertCreated();
        $this->assertSame('+573001234567', DB::table('Usuario')->value('N_Telefono'));
        $this->assertSame('Calle prueba 123', DB::table('Direccion')->value('Direccion'));
        $this->assertSame('empresa', DB::table('Perfil_Cliente')->value('Tipo'));
        $this->postJson('/api/login', $data)->assertOk()->assertJsonPath('user.isAdmin', false);
    }

    public function test_checkout_retry_payment_and_expiry(): void
    {
        config(['ferremax.trial_payments' => true]);
        DB::table('Rol')->insert(['Id_Rol' => 1, 'Nombre_Rol' => 'cliente']);
        DB::table('Usuario')->insert(['Id_Usuario' => 1, 'Id_Rol' => 1, 'Nombre' => 'Cliente',
            'Correo' => 'compra@example.test', 'Password_Hash' => 'unused', 'Estado' => 'activo']);
        DB::table('Sesion')->insert(['Id_Usuario' => 1, 'Token_Hash' => hash('sha256', 'test-token'), 'Expira_En' => '2099-01-01']);
        DB::table('Ferreteria')->insert(['Id_Ferreteria' => 1, 'Id_Usuario' => 1, 'Nombre' => 'Pruebas', 'NIT' => 'test', 'Estado' => 'activo']);
        DB::table('Categoria')->insert(['Id_Categoria' => 1, 'Nombre' => 'herramientas', 'Estado' => 'activo']);
        DB::table('Producto')->insert(['Id_Producto' => 1, 'Id_Ferreteria' => 1, 'Id_Categoria' => 1,
            'Nombre' => 'Original', 'Codigo' => 'TEST', 'Precio' => 1000, 'Estado_Publicacion' => 'activo']);
        DB::table('Inventario')->insert(['Id_Producto' => 1, 'Stock_Total' => 2]);
        $headers = ['Authorization' => 'Bearer test-token'];
        $body = ['items' => [['product_id' => 1, 'quantity' => 1]], 'address' => 'Calle de prueba 123',
            'city' => 'Bogota', 'phone' => '+573001234567', 'requestId' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'total' => 1];
        $first = $this->postJson('/api/orders', $body, $headers)->assertCreated();
        $id = $first->json('order.id');
        config(['ferremax.wompi_enabled' => true, 'ferremax.wompi_public' => 'pub_test_fixture',
            'ferremax.wompi_private' => 'prv_test_fixture', 'ferremax.wompi_integrity' => 'fixture-integrity',
            'ferremax.wompi_events' => 'fixture-events']);
        $url = $this->postJson('/api/orders/'.$id.'/payment/wompi', [], $headers)->assertOk()->json('url');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('2100000', $query['amount-in-cents']);
        $this->assertSame(hash('sha256', $query['reference'].'2100000COPfixture-integrity'), $query['signature:integrity']);
        $event = ['event' => 'transaction.updated', 'environment' => 'test', 'timestamp' => 123,
            'data' => ['transaction' => ['id' => 'test-transaction']],
            'signature' => ['properties' => ['transaction.id'], 'checksum' => 'invalid']];
        $this->postJson('/api/payments/wompi/events', $event)->assertUnauthorized();
        Http::fake(['sandbox.wompi.co/*' => Http::response(['data' => [
            'id' => 'test-transaction', 'reference' => $query['reference'], 'amount_in_cents' => 2100000,
            'currency' => 'COP', 'status' => 'DECLINED',
        ]])]);
        $event['signature']['checksum'] = hash('sha256', 'test-transaction123fixture-events');
        $this->postJson('/api/payments/wompi/events', $event)->assertOk();
        $this->assertSame('rechazado', DB::table('Intento_Pago')->where('Clave', $query['reference'])->value('Estado'));
        DB::table('Intento_Pago')->where('Clave', $query['reference'])->delete();
        $this->assertEquals(21000, $first->json('order.total'));
        $this->postJson('/api/orders', $body, $headers)->assertOk()->assertJsonPath('order.id', $id);
        $this->assertEquals(1, DB::table('Inventario')->value('Stock_Total'));
        $this->postJson('/api/orders', array_replace($body, ['address' => 'Otra direccion']), $headers)->assertStatus(409);
        $payment = ['outcome' => 'declined', 'requestId' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'];
        $this->postJson('/api/orders/'.$id.'/payment/simulate', $payment, $headers)->assertOk()->assertJsonPath('status', 'rechazado');
        $this->postJson('/api/orders/'.$id.'/payment/simulate', $payment, $headers)->assertOk();
        $this->assertSame(1, DB::table('Intento_Pago')->count());
        $payment = ['outcome' => 'approved', 'requestId' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc'];
        $this->postJson('/api/orders/'.$id.'/payment/simulate', $payment, $headers)->assertOk()->assertJsonPath('status', 'pagado');
        $this->postJson('/api/orders/'.$id.'/payment/simulate', $payment, $headers)->assertOk();
        $this->assertSame(1, DB::table('Venta')->count());
        $this->assertSame(1, DB::table('Aviso_Pedido')->count());
        $this->getJson('/api/admin/notifications', $headers)->assertForbidden();
        $this->assertEquals(1, DB::table('Inventario')->value('Stock_Total'));
        $body['requestId'] = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';
        $second = $this->postJson('/api/orders', $body, $headers)->assertCreated()->json('order.id');
        DB::table('Checkout_Web')->where('Id_Pedido', $second)->update(['Expira_En' => '2000-01-01']);
        $this->assertSame(1, ReservationExpiry::run());
        $this->assertSame(0, ReservationExpiry::run());
        $this->assertEquals(1, DB::table('Inventario')->value('Stock_Total'));
        $this->postJson('/api/orders/'.$second.'/payment/simulate', $payment, $headers)->assertStatus(409);
        DB::table('Producto')->where('Id_Producto', 1)->update(['Estado_Publicacion' => 'inactivo', 'Nombre' => 'Editado']);
        $body['requestId'] = 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee';
        $this->postJson('/api/orders', $body, $headers)->assertNotFound();
        $this->getJson('/api/orders/'.$id.'/payment')->assertUnauthorized();
        $this->assertSame('Original', DB::table('Detalle_Pedido')->where('Id_Pedido', $id)->value('Nombre_Producto'));
    }

    public function test_private_routes_require_authentication(): void
    {
        foreach (['/api/me', '/api/orders', '/api/orders/1', '/api/preferences', '/api/admin/stats', '/api/admin/reports/sales'] as $url) {
            $this->getJson($url)->assertUnauthorized()->assertJsonStructure(['error']);
        }
        $this->postJson('/api/products', [])->assertUnauthorized();
        $this->postJson('/api/orders', [])->assertUnauthorized();
    }

    public function test_catalog_and_validation_contract(): void
    {
        $this->getJson('/api/products')->assertOk()->assertExactJson(['products' => []]);
        $this->getJson('/api/products/999')->assertNotFound();
        $this->getJson('/api/products?max_price=incorrecto')->assertStatus(400);
        $this->postJson('/api/register', ['email' => 'incorrecto'])->assertStatus(400);
        $this->postJson('/api/login', [])->assertStatus(400);
    }

    public function test_site_serves_public_files_and_blocks_private_files(): void
    {
        $this->get('/')->assertRedirect('/html/home.html');
        $this->get('/html/home.html')->assertOk();
        $this->get('/js/api.js')->assertOk();
        foreach (['/server/app.py', '/server/.env', '/database/schema.sql', '/laravel/.env', '/.env', '/html/../server/app.py'] as $url) {
            $this->get($url)->assertNotFound();
        }
    }
}
