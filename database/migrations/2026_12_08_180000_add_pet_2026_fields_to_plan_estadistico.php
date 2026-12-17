<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('micrositio_planes_estadisticos', function (Blueprint $table): void {
            $table->string('documento_detalle')->nullable();
            $table->json('plan_lineas')->nullable();
            $table->string('plan_resumen')->nullable();
            $table->string('plan_bpin')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('micrositio_planes_estadisticos', function (Blueprint $table): void {
            $table->dropColumn(['documento_detalle', 'plan_lineas', 'plan_resumen', 'plan_bpin']);
        });
    }
};
