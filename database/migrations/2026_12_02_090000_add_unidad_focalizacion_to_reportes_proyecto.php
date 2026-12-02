<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reportes_proyecto', function (Blueprint $table): void {
            $table->string('unidad_focalizacion', 24)->nullable()->after('justificacion_focalizacion');
        });
    }

    public function down(): void
    {
        Schema::table('reportes_proyecto', function (Blueprint $table): void {
            $table->dropColumn('unidad_focalizacion');
        });
    }
};
