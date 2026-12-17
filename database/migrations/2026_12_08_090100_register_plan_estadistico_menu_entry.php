<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const URL = '/micrositio/plan-estadistico';

    public function up(): void
    {
        if (! Schema::hasTable('micrositio_menus') || ! Schema::hasTable('micrositio_secciones')) {
            return;
        }

        $existente = DB::table('micrositio_menus')->where('url', self::URL)->first();

        if ($existente) {
            DB::table('micrositio_menus')->where('id', $existente->id)->update([
                'texto' => 'Plan Estadístico',
                'updated_at' => now(),
            ]);
        } else {
            DB::table('micrositio_menus')->insert([
                'texto' => 'Plan Estadístico',
                'url' => self::URL,
                'orden' => 6,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->publishCurrentMenu();
    }

    public function down(): void
    {
        if (! Schema::hasTable('micrositio_menus') || ! Schema::hasTable('micrositio_secciones')) {
            return;
        }

        DB::table('micrositio_menus')->where('url', self::URL)->delete();
        $this->publishCurrentMenu();
    }

    private function publishCurrentMenu(): void
    {
        $records = DB::table('micrositio_menus')->orderBy('orden')->orderBy('id')->get()->map(fn (object $record): array => [
            'id' => (int) $record->id,
            'atributos' => [
                'texto' => (string) $record->texto,
                'url' => (string) $record->url,
                'orden' => (int) $record->orden,
            ],
        ])->all();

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
