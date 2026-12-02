<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reporte_proyecto_distribuciones', function (Blueprint $table): void {
            $table->unsignedBigInteger('cantidad')->default(0)->after('comprometido');
        });
    }

    public function down(): void
    {
        Schema::table('reporte_proyecto_distribuciones', function (Blueprint $table): void {
            $table->dropColumn('cantidad');
        });
    }
};
