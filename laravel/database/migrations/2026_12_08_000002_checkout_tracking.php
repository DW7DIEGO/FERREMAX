<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('Checkout_Web', function (Blueprint $table) {
            $table->string('Clave', 80)->primary();
            $table->unsignedInteger('Id_Usuario');
            $table->unsignedInteger('Id_Pedido')->unique();
            $table->string('Huella', 64);
            $table->dateTime('Expira_En');
            $table->boolean('Liberado')->default(false);
        });
        Schema::create('Intento_Pago', function (Blueprint $table) {
            $table->string('Clave', 80)->primary();
            $table->unsignedInteger('Id_Pedido')->index();
            $table->string('Estado', 30);
            $table->string('Proveedor', 30)->default('simulado');
            $table->timestamp('Fecha')->useCurrent();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Exporta pedidos e intentos antes de preparar una reversión explícita.');
    }
};
