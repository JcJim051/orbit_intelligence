<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $datos = [
            'nombre' => 'INSTITUTO DEPARTAMENTAL DE TRANSITO Y TRANSPORTE',
            'sigla' => 'TRANSITO Y TRANSPORTE',
            'tipo' => 'descentralizado',
            'hoja_matriz' => 'TRANSITO',
            'activo' => true,
            'deleted_at' => null,
            'updated_at' => now(),
        ];

        if (DB::table('dependencias')->where('codigo', 'TRANSITO')->exists()) {
            DB::table('dependencias')->where('codigo', 'TRANSITO')->update($datos);

            return;
        }

        DB::table('dependencias')->insert($datos + [
            'codigo' => 'TRANSITO',
            'created_at' => now(),
        ]);
    }

    public function down(): void
    {
        // La dependencia es un registro oficial del catálogo y no debe eliminarse al revertir.
    }
};
