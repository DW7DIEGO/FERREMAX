<?php

use App\Http\Controllers\ReservationExpiry;
use App\Http\Controllers\WompiController;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('ferremax:expire-reservations', function () {
    $this->info('Reservas liberadas: '.ReservationExpiry::run());
});

Artisan::command('ferremax:reconcile-wompi {transaction}', function () {
    app(WompiController::class)->reconcile($this->argument('transaction'));
    $this->info('Transaccion consultada y reconciliada');
});

Artisan::command('ferremax:reconcile-pending', function () {
    $ids = DB::table('Intento_Pago')->where('Proveedor', 'wompi')
        ->where('Estado', 'pendiente')->whereNotNull('Transaccion')->pluck('Transaccion');
    foreach ($ids as $id) {
        try {
            app(WompiController::class)->reconcile($id);
        } catch (Throwable $error) {
            $this->error('No se pudo reconciliar una transaccion. Reintenta el comando.');
        }
    }
});
Schedule::command('ferremax:expire-reservations')->everyMinute()->withoutOverlapping();
Schedule::command('ferremax:reconcile-pending')->everyFiveMinutes()->withoutOverlapping();
