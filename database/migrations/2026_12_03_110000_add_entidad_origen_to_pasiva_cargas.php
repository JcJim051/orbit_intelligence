<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pasiva_cargas', function (Blueprint $table): void {
            $table->string('entidad_origen', 40)->default('general')->after('seguimiento_id');
            $table->index(['seguimiento_id', 'entidad_origen', 'es_vigente'], 'pasiva_cargas_entidad_vigente_idx');
        });

        DB::statement('CREATE UNIQUE INDEX pasiva_cargas_una_vigente_por_entidad ON pasiva_cargas (seguimiento_id, entidad_origen) WHERE es_vigente = true');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS pasiva_cargas_una_vigente_por_entidad');

        Schema::table('pasiva_cargas', function (Blueprint $table): void {
            $table->dropIndex('pasiva_cargas_entidad_vigente_idx');
            $table->dropColumn('entidad_origen');
        });
    }
};
