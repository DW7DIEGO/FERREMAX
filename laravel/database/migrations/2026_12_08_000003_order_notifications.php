<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('Aviso_Pedido', function (Blueprint $table) {
            $table->unsignedInteger('Id_Pedido')->primary();
            $table->timestamp('Creado_En')->useCurrent();
            $table->timestamp('Leido_En')->nullable();
            $table->unsignedInteger('Leido_Por')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Exporta los avisos antes de preparar una reversión.');
    }
};
