<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            '0FON' => 'Fuente interna 0FON · Instituto de Turismo del Meta',
            'OP' => 'Fuente interna OP · Instituto de Turismo del Meta',
        ] as $codigo => $nombre) {
            DB::table('fuentes_financiacion')->insertOrIgnore([
                [
                    'codigo' => $codigo,
                    'nombre' => $nombre,
                    'tipo' => 'Descentralizado · Turismo',
                    'grupo_reporte' => 'otros',
                    'activo' => true,
                    'updated_at' => now(),
                    'created_at' => now(),
                    'deleted_at' => null,
                ],
            ]);
        }
    }

    public function down(): void
    {
        DB::table('fuentes_financiacion')
            ->where(function ($query): void {
                $query->where('codigo', '0FON')
                    ->where('nombre', 'Fuente interna 0FON · Instituto de Turismo del Meta');
            })
            ->orWhere(function ($query): void {
                $query->where('codigo', 'OP')
                    ->where('nombre', 'Fuente interna OP · Instituto de Turismo del Meta');
            })
            ->delete();
    }
};
