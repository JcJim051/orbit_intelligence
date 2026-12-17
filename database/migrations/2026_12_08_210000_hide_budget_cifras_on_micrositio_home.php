<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private const DESCRIPCIONES = [
        'Presupuesto definitivo de inversión y funcionamiento (pasiva)',
        'Pagado sobre definitivo ($1,30 billones)',
        'Participación del SGR en el definitivo ($2,24 billones)',
        'Participación del SGP en el definitivo ($603 mil millones)',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('micrositio_cifras')) {
            return;
        }

        if (! Schema::hasColumn('micrositio_cifras', 'activo')) {
            Schema::table('micrositio_cifras', function (Blueprint $table) {
                $table->boolean('activo')->default(true);
            });
        }

        DB::table('micrositio_cifras')
            ->whereIn('descripcion', self::DESCRIPCIONES)
            ->update(['activo' => false, 'updated_at' => now()]);

        $this->publicar();
    }

    public function down(): void
    {
        if (! Schema::hasTable('micrositio_cifras') || ! Schema::hasColumn('micrositio_cifras', 'activo')) {
            return;
        }

        DB::table('micrositio_cifras')
            ->whereIn('descripcion', self::DESCRIPCIONES)
            ->update(['activo' => true, 'updated_at' => now()]);

        Schema::table('micrositio_cifras', function (Blueprint $table) {
            $table->dropColumn('activo');
        });

        $this->publicar();
    }

    private function publicar(): void
    {
        if (! Schema::hasTable('micrositio_secciones')) {
            return;
        }

        $tieneActivo = Schema::hasColumn('micrositio_cifras', 'activo');
        $records = DB::table('micrositio_cifras')->orderBy('orden')->orderBy('id')->get()->map(function (object $record) use ($tieneActivo): array {
            $fecha = $record->fecha_corte ? substr((string) $record->fecha_corte, 0, 10) : null;
            $atributos = [
                'valor' => (string) $record->valor,
                'origen' => $record->origen ?: 'manual',
                'criterio' => $record->criterio ?: 'activos',
                'etiqueta' => $record->etiqueta,
                'descripcion' => (string) $record->descripcion,
                'fuente' => (string) $record->fuente,
                'fecha_corte' => $fecha,
                'es_ejemplo' => (bool) $record->es_ejemplo,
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

        $existe = DB::table('micrositio_secciones')->where('clave', 'cifras')->exists();
        $valores = [
            'publicado' => json_encode(['registros' => $records], JSON_THROW_ON_ERROR),
            'publicado_en' => now(),
            'updated_at' => now(),
        ];

        if (! $existe) {
            $valores['created_at'] = now();
        }

        DB::table('micrositio_secciones')->updateOrInsert(['clave' => 'cifras'], $valores);
    }
};
