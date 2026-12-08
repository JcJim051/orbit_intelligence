<?php

use App\Models\MicrositioPlanEstadistico;
use App\Models\MicrositioPublicacion;
use App\Services\Micrositio\PublicadorMicrositio;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private array $titulos = [
        'I-PE-04 — Instructivo para el desarrollo del Plan Estadístico Departamental',
        'Metodología para el desarrollo de planes estadísticos',
    ];

    public function up(): void
    {
        Schema::table('micrositio_publicaciones', function (Blueprint $table): void {
            $table->string('grupo', 160)->nullable()->after('resumen');
            $table->string('enlace', 500)->nullable()->after('grupo');
        });

        Schema::create('micrositio_planes_estadisticos', function (Blueprint $table): void {
            $table->id();
            $table->string('hero_titulo');
            $table->text('hero_definicion')->nullable();
            $table->string('hero_boton')->nullable();
            $table->string('hero_boton_ancla', 80)->nullable();
            $table->string('hero_imagen_path')->nullable();
            $table->string('hero_imagen_alt')->nullable();
            $table->string('hero_credito')->nullable();
            $table->string('documento_etiqueta')->nullable();
            $table->string('documento_titulo');
            $table->string('documento_aprobacion')->nullable();
            $table->date('documento_fecha')->nullable();
            $table->string('documento_enlace', 500)->nullable();
            $table->string('documento_archivo_path')->nullable();
            $table->string('documento_nombre_archivo')->nullable();
            $table->json('accesos')->nullable();
            $table->string('fases_titulo')->nullable();
            $table->json('fases')->nullable();
            $table->text('diagnostico_texto')->nullable();
            $table->string('diagnostico_enlace', 500)->nullable();
            $table->string('diagnostico_archivo_path')->nullable();
            $table->string('diagnostico_nombre_archivo')->nullable();
            $table->json('normas')->nullable();
            $table->json('inventario')->nullable();
            $table->string('sicode_texto')->nullable();
            $table->string('sicode_url', 500)->nullable();
            $table->string('gobernanza_titulo')->nullable();
            $table->text('gobernanza_acto')->nullable();
            $table->text('gobernanza_miembros')->nullable();
            $table->boolean('icet_visible')->default(true);
            $table->string('icet_titulo')->nullable();
            $table->text('icet_texto')->nullable();
            $table->string('icet_enlace', 500)->nullable();
            $table->string('icet_enlace_texto')->nullable();
            $table->string('icet_fuente')->nullable();
            $table->string('icet_boletin_url', 500)->nullable();
            $table->string('icet_boletin_texto')->nullable();
            $table->unsignedSmallInteger('icet_anio_base')->nullable();
            $table->unsignedSmallInteger('icet_anio_comparado')->nullable();
            $table->json('icet_figuras')->nullable();
            $table->json('glosario')->nullable();
            $table->boolean('mostrar_pendientes')->default(true);
            $table->timestamps();
        });

        $this->copiarImagen();

        MicrositioPlanEstadistico::query()->create(MicrositioPlanEstadistico::semilla());
        app(PublicadorMicrositio::class)->publicar('plan_estadistico');

        $this->sembrarDocumentos();
    }

    public function down(): void
    {
        $ids = DB::table('micrositio_publicaciones')->whereIn('titulo', $this->titulos)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        DB::table('micrositio_publicaciones')->whereIn('id', $ids)->delete();
        $this->retirarDelSnapshot($ids);

        Schema::dropIfExists('micrositio_planes_estadisticos');
        DB::table('micrositio_secciones')->where('clave', 'plan_estadistico')->delete();

        Schema::table('micrositio_publicaciones', function (Blueprint $table): void {
            $table->dropColumn(['grupo', 'enlace']);
        });
    }

    private function copiarImagen(): void
    {
        $origen = public_path('img/micrositio/plan-estadistico/atardecer-llanero-rio-meta.jpg');
        $destino = storage_path('app/public/'.MicrositioPlanEstadistico::IMAGEN_RESPALDO);

        if (! is_file($origen)) {
            return;
        }

        if (! is_dir(dirname($destino))) {
            mkdir(dirname($destino), 0755, true);
        }

        if (! is_file($destino)) {
            copy($origen, $destino);
        }
    }

    private function sembrarDocumentos(): void
    {
        $documentos = [
            [
                'tipo' => 'Plan Estadístico',
                'titulo' => $this->titulos[0],
                'fecha' => '2024-03-04',
                'resumen' => 'v01, 2024',
                'grupo' => 'Lineamientos departamentales',
                'enlace' => 'https://devx.meta.gov.co/media/centrodocumentacion/2024/03/04/I-PE-04_INSTRUCTIVO_PARA_EL_DESARROLLO_DEL_PLAN_ESTAD%C3%8DSTICO_DEPARTAMENTAL_V1.pdf',
                'es_ejemplo' => false,
                'orden' => 100,
            ],
            [
                'tipo' => 'Plan Estadístico',
                'titulo' => $this->titulos[1],
                'fecha' => '2020-01-01',
                'resumen' => '2020',
                'grupo' => 'Lineamientos departamentales',
                'enlace' => 'https://www.dane.gov.co/files/sen/planificacion/metodologia/metodologia-desarrollo-planes-estadisticos.pdf',
                'es_ejemplo' => false,
                'orden' => 110,
            ],
        ];

        $nuevos = [];

        foreach ($documentos as $documento) {
            $registro = MicrositioPublicacion::query()->create($documento);
            $nuevos[] = [
                'id' => (int) $registro->getKey(),
                'atributos' => $registro->atributosPublicables(),
            ];
        }

        $this->anexarPublicaciones($nuevos);
    }

    /**
     * @param  list<array{id: int, atributos: array<string, mixed>}>  $nuevos
     */
    private function anexarPublicaciones(array $nuevos): void
    {
        $seccion = DB::table('micrositio_secciones')->where('clave', 'publicaciones')->first();
        $payload = ['registros' => []];

        if ($seccion && is_string($seccion->publicado)) {
            $decodificado = json_decode($seccion->publicado, true);
            if (is_array($decodificado) && is_array($decodificado['registros'] ?? null)) {
                $payload = $decodificado;
            }
        }

        $payload['registros'] = array_values(array_merge($payload['registros'], $nuevos));
        usort($payload['registros'], function (array $a, array $b): int {
            $orden = ((int) ($a['atributos']['orden'] ?? 0)) <=> ((int) ($b['atributos']['orden'] ?? 0));

            return $orden !== 0 ? $orden : ((int) $a['id']) <=> ((int) $b['id']);
        });

        $valores = [
            'publicado' => json_encode($payload, JSON_THROW_ON_ERROR),
            'publicado_en' => now(),
            'updated_at' => now(),
        ];

        if ($seccion === null) {
            $valores['created_at'] = now();
        }

        DB::table('micrositio_secciones')->updateOrInsert(['clave' => 'publicaciones'], $valores);
    }

    /**
     * @param  list<int>  $ids
     */
    private function retirarDelSnapshot(array $ids): void
    {
        $seccion = DB::table('micrositio_secciones')->where('clave', 'publicaciones')->first();

        if ($seccion === null || ! is_string($seccion->publicado)) {
            return;
        }

        $payload = json_decode($seccion->publicado, true);

        if (! is_array($payload) || ! is_array($payload['registros'] ?? null)) {
            return;
        }

        $payload['registros'] = array_values(array_filter(
            $payload['registros'],
            fn (mixed $registro): bool => is_array($registro)
                && ! in_array((int) ($registro['id'] ?? 0), $ids, true)
                && ! in_array((string) ($registro['atributos']['titulo'] ?? ''), $this->titulos, true),
        ));

        DB::table('micrositio_secciones')->where('clave', 'publicaciones')->update([
            'publicado' => json_encode($payload, JSON_THROW_ON_ERROR),
            'publicado_en' => now(),
            'updated_at' => now(),
        ]);
    }
};
