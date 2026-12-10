<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('micrositio_politicas', function (Blueprint $table) {
            $table->string('estado_ciclo')->default('adoptada');
            $table->string('enlace_responsable', 150)->nullable();
            $table->json('inventario_documentos')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('micrositio_politicas', function (Blueprint $table) {
            $table->dropColumn(['estado_ciclo', 'enlace_responsable', 'inventario_documentos']);
        });
    }
};
