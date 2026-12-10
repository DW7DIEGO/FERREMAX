<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('Intento_Pago', function (Blueprint $table) {
            $table->string('Transaccion', 100)->nullable()->unique();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Conserva las referencias de transacciones para auditoría.');
    }
};
