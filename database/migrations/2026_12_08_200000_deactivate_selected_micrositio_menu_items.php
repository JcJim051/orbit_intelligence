<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('micrositio_menus')) {
            return;
        }

        if (! Schema::hasColumn('micrositio_menus', 'activo')) {
            Schema::table('micrositio_menus', function (Blueprint $table) {
                $table->boolean('activo')->default(true)->after('orden');
            });
        }

        DB::table('micrositio_menus')
            ->where(function ($consulta): void {
                $consulta->whereIn('url', [
                    '/micrositio/geovisores',
                    '/micrositio/analisis-geoespacial',
                ])->orWhereIn('texto', [
                    'Plan estratégico',
                    'Plan estrategico',
                    'Geovisores',
                    'Análisis geoespacial',
                    'Analisis geoespacial',
                ]);
            })
            ->update(['activo' => false, 'updated_at' => now()]);

        $this->publicarMenu();
    }

    public function down(): void
    {
        if (! Schema::hasTable('micrositio_menus') || ! Schema::hasColumn('micrositio_menus', 'activo')) {
            return;
        }

        DB::table('micrositio_menus')
            ->where(function ($consulta): void {
                $consulta->whereIn('url', [
                    '/micrositio/geovisores',
                    '/micrositio/analisis-geoespacial',
                ])->orWhereIn('texto', [
                    'Plan estratégico',
                    'Plan estrategico',
                    'Geovisores',
                    'Análisis geoespacial',
                    'Analisis geoespacial',
                ]);
            })
            ->update(['activo' => true, 'updated_at' => now()]);

        Schema::table('micrositio_menus', function (Blueprint $table) {
            $table->dropColumn('activo');
        });

        $this->publicarMenu();
    }

    private function publicarMenu(): void
    {
        if (! Schema::hasTable('micrositio_secciones')) {
            return;
        }

        $tieneActivo = Schema::hasColumn('micrositio_menus', 'activo');
        $records = DB::table('micrositio_menus')->orderBy('orden')->orderBy('id')->get()->map(function (object $record) use ($tieneActivo): array {
            $atributos = [
                'texto' => (string) $record->texto,
                'url' => (string) $record->url,
                'orden' => (int) $record->orden,
            ];

            if ($tieneActivo) {
                $atributos['activo'] = (bool) $record->activo;
            }

            return [
                'id' => (int) $record->id,
                'atributos' => $atributos,
            ];
        })->all();

        $existe = DB::table('micrositio_secciones')->where('clave', 'menu')->exists();
        $valores = [
            'publicado' => json_encode(['registros' => $records], JSON_THROW_ON_ERROR),
            'publicado_en' => now(),
            'updated_at' => now(),
        ];

        if (! $existe) {
            $valores['created_at'] = now();
        }

        DB::table('micrositio_secciones')->updateOrInsert(['clave' => 'menu'], $valores);
    }
};
