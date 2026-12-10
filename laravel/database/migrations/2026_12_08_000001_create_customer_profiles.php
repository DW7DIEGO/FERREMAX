<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('Perfil_Cliente', function (Blueprint $table) {
            $table->unsignedInteger('Id_Usuario')->primary();
            $table->string('Tipo', 20)->default('natural');
            $table->string('Razon_Social', 150)->nullable();
            $table->string('NIT', 20)->nullable();
            $table->string('Direccion_Comercial', 255)->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La reversión elimina perfiles. Exporta los datos y prepara una reversión explícita.');
    }
};
