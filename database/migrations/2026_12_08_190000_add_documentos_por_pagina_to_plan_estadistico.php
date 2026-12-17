<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('micrositio_planes_estadisticos', function (Blueprint $table): void {
            $table->unsignedTinyInteger('documentos_por_pagina')->default(4);
        });
    }

    public function down(): void
    {
        Schema::table('micrositio_planes_estadisticos', function (Blueprint $table): void {
            $table->dropColumn('documentos_por_pagina');
        });
    }
};
