<?php

namespace Database\Seeders;

use App\Models\MicrositioPlanEstadistico;
use App\Models\MicrositioPublicacion;
use App\Models\MicrositioSeccion;
use App\Services\Micrositio\PublicadorMicrositio;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MicrositioPlanEstadisticoSeeder extends Seeder
{
    private const INSTRUCTIVO = 'https://devx.meta.gov.co/media/centrodocumentacion/2024/03/04/I-PE-04_INSTRUCTIVO_PARA_EL_DESARROLLO_DEL_PLAN_ESTAD%C3%8DSTICO_DEPARTAMENTAL_V1.pdf';

    private const METODOLOGIA = 'https://www.dane.gov.co/files/sen/planificacion/metodologia/metodologia-desarrollo-planes-estadisticos.pdf';

    private const PEN = 'http://sen.gov.co/conozca-el-sen/instrumentos/planificacion-articulacion-estadistica/plan-estadistico-nacional-2023-2027';

    public function run(): void
    {
        $this->copiarImagen();
        $plan = $this->rellenarPlan();
        $this->sembrarDocumentos();
        $this->asegurarMenu();
        $this->publicarHuecos($plan);
    }

    private function rellenarPlan(): MicrositioPlanEstadistico
    {
        $plan = MicrositioPlanEstadistico::query()->orderBy('id')->first();
        $semilla = $this->semilla();

        if ($plan === null) {
            return MicrositioPlanEstadistico::query()->create($semilla);
        }

        $cambios = [];

        foreach ($semilla as $clave => $valor) {
            if ($this->ausente($plan->getAttribute($clave)) && ! $this->ausente($valor)) {
                $cambios[$clave] = $valor;
            }
        }

        if ($cambios !== []) {
            $plan->update($cambios);
        }

        return $plan->fresh() ?? $plan;
    }

    private function publicarHuecos(MicrositioPlanEstadistico $plan): void
    {
        $seccion = MicrositioSeccion::query()->where('clave', 'plan_estadistico')->first();
        $registros = is_array($seccion?->publicado) ? ($seccion->publicado['registros'] ?? null) : null;

        if (! is_array($registros) || $registros === []) {
            app(PublicadorMicrositio::class)->publicar('plan_estadistico');

            return;
        }

        $atributos = is_array($registros[0]['atributos'] ?? null) ? $registros[0]['atributos'] : [];
        $actuales = $plan->atributosPublicables();
        $cambio = false;

        foreach ($actuales as $clave => $valor) {
            if ($this->ausente($atributos[$clave] ?? null) && ! $this->ausente($valor)) {
                $atributos[$clave] = $valor;
                $cambio = true;
            }
        }

        if (! $cambio) {
            return;
        }

        $publicado = $seccion->publicado;
        $publicado['registros'][0]['id'] = (int) $plan->getKey();
        $publicado['registros'][0]['atributos'] = $atributos;
        $seccion->update(['publicado' => $publicado, 'publicado_en' => now()]);
    }

    private function sembrarDocumentos(): void
    {
        $nuevos = [];

        foreach ($this->documentos() as $documento) {
            $existente = MicrositioPublicacion::query()->where('titulo', $documento['titulo'])->first();

            if ($existente !== null) {
                continue;
            }

            $registro = MicrositioPublicacion::query()->create($documento);
            $nuevos[] = [
                'id' => (int) $registro->getKey(),
                'atributos' => $registro->atributosPublicables(),
            ];
        }

        if ($nuevos === []) {
            return;
        }

        $seccion = DB::table('micrositio_secciones')->where('clave', 'publicaciones')->first();
        $payload = ['registros' => []];

        if ($seccion && is_string($seccion->publicado)) {
            $decodificado = json_decode($seccion->publicado, true);
            if (is_array($decodificado) && is_array($decodificado['registros'] ?? null)) {
                $payload = $decodificado;
            }
        }

        $ids = array_map(fn (array $registro): int => (int) ($registro['id'] ?? 0), $payload['registros']);

        foreach ($nuevos as $nuevo) {
            if (! in_array($nuevo['id'], $ids, true)) {
                $payload['registros'][] = $nuevo;
            }
        }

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

    private function asegurarMenu(): void
    {
        $url = '/micrositio/plan-estadistico';

        if (DB::table('micrositio_menus')->where('url', $url)->exists()) {
            return;
        }

        DB::table('micrositio_menus')->insert([
            'texto' => 'Plan Estadístico',
            'url' => $url,
            'orden' => 6,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(PublicadorMicrositio::class)->publicar('menu');
    }

    private function copiarImagen(): void
    {
        $origen = public_path('img/micrositio/plan-estadistico/atardecer-llanero-rio-meta.jpg');
        $destino = storage_path('app/public/'.MicrositioPlanEstadistico::IMAGEN_RESPALDO);

        if (! is_file($origen) || is_file($destino)) {
            return;
        }

        if (! is_dir(dirname($destino))) {
            mkdir(dirname($destino), 0755, true);
        }

        copy($origen, $destino);
    }

    private function copiarLogo(string $archivo): ?string
    {
        $origen = public_path('img/micrositio/plan-estadistico/logos/'.$archivo);

        if (! is_file($origen)) {
            return null;
        }

        $ruta = 'micrositio/plan-estadistico/logos/'.$archivo;

        if (! Storage::disk('public')->exists($ruta)) {
            Storage::disk('public')->put($ruta, (string) file_get_contents($origen));
        }

        return $ruta;
    }

    private function responde(string $url): bool
    {
        try {
            $respuesta = Http::timeout(12)
                ->withHeaders(['User-Agent' => 'GIEE-micrositio'])
                ->withOptions(['http_errors' => false])
                ->head($url);

            if (in_array($respuesta->status(), [405, 403, 401, 400], true)) {
                $respuesta = Http::timeout(12)
                    ->withHeaders(['User-Agent' => 'GIEE-micrositio'])
                    ->withOptions(['http_errors' => false])
                    ->get($url);
            }

            return ! in_array($respuesta->status(), [404, 410], true);
        } catch (Throwable) {
            return true;
        }
    }

    private function ausente(mixed $valor): bool
    {
        if ($valor === null || $valor === '') {
            return true;
        }

        return is_array($valor) && $valor === [];
    }

    /**
     * @return array<string, mixed>
     */
    private function semilla(): array
    {
        return [
            'hero_titulo' => 'Plan Estadístico Departamental del Meta',
            'hero_eyebrow' => 'Sistema Integral de Información Departamental · SIID',
            'hero_enfasis' => 'Departamental',
            'hero_definicion' => 'Conocer el territorio para decidir mejor: 29 municipios, una sola hoja de ruta estadística.',
            'hero_imagen_path' => MicrositioPlanEstadistico::IMAGEN_RESPALDO,
            'hero_imagen_alt' => 'Atardecer llanero en el río Meta',
            'hero_credito' => 'Foto: «Atardecer llanero río Meta 01» · Jairo Alexis Torres Daza 22 · CC BY-SA 4.0 · Wikimedia Commons',
            'mostrar_mapa' => true,
            'documento_etiqueta' => 'Documento destacado',
            'documento_titulo' => 'Documento de formulación del PET — Plan Estadístico Departamental del Meta',
            'documento_aprobacion' => 'Aprobado por el DANE',
            'fases_titulo' => 'Metodología · Las cuatro fases del plan',
            'fases_fuente' => 'Fuente: I-PE-04 — Instructivo para el desarrollo del Plan Estadístico Departamental, Gráfica 2 (SIID 2021)',
            'fases' => [
                ['titulo' => 'Formulación', 'descripcion' => '', 'orden' => 1],
                ['titulo' => 'Implementación', 'descripcion' => '', 'orden' => 2],
                ['titulo' => 'Seguimiento', 'descripcion' => '', 'orden' => 3],
                ['titulo' => 'Evaluación', 'descripcion' => '', 'orden' => 4],
            ],
            'tarjetas' => [
                ['clave' => 'diagnostico', 'numero' => '02', 'titulo' => 'Diagnóstico', 'orden' => 2, 'visible' => true],
                ['clave' => 'inventario', 'numero' => '03', 'titulo' => 'Inventario de información estadística', 'orden' => 3, 'visible' => true],
                ['clave' => 'marco', 'numero' => '04', 'titulo' => 'Marco jurídico', 'orden' => 4, 'visible' => true],
                ['clave' => 'documentos', 'numero' => '05', 'titulo' => 'Documentos', 'orden' => 5, 'visible' => true],
                ['clave' => 'comite', 'numero' => '06', 'titulo' => 'Comité técnico del SIID', 'orden' => 6, 'visible' => true],
                ['clave' => 'icet', 'numero' => '07', 'titulo' => 'ICET — Capacidad estadística territorial', 'orden' => 7, 'visible' => true],
            ],
            'diagnostico_items' => [
                ['numero' => '1', 'titulo' => 'Ecosistema de datos', 'texto' => 'Actores, productores y usuarios de información estadística.', 'orden' => 1],
                ['numero' => '2', 'titulo' => 'Oferta y demanda de información', 'texto' => 'Cruce entre la información disponible y la requerida.', 'orden' => 2],
                ['numero' => '3', 'titulo' => 'Línea Base de Indicadores (LBI)', 'texto' => 'Indicadores estratégicos priorizados.', 'orden' => 3],
            ],
            'diagnostico_caja_titulo' => 'Documento de diagnóstico',
            'diagnostico_caja_texto' => 'Se publicará cuando la GIEE lo confirme.',
            'diagnostico_fuente' => 'Fuente: I-PE-04 — Instructivo para el desarrollo del Plan Estadístico Departamental',
            'normas_fuente' => 'Fuentes: I-PE-04 y portal del SEN (sen.gov.co).',
            'normas' => [
                ['grupo' => 'Departamental', 'norma' => 'Ordenanza 652 de 2008', 'anio' => '2008', 'descripcion' => 'Crea el Sistema Integral de Información Departamental (SIID), instancia de apoyo a la coordinación de la actividad estadística del Meta.', 'enlace' => '', 'orden' => 1],
                ['grupo' => 'Departamental', 'norma' => 'Ordenanza 744 de 2010', 'anio' => '2010', 'descripcion' => 'Modifica la Ordenanza 652 de 2008.', 'enlace' => '', 'orden' => 2],
                ['grupo' => 'Departamental', 'norma' => 'Acto de adopción del Plan Estadístico Departamental', 'anio' => '', 'descripcion' => '', 'enlace' => '', 'orden' => 3],
                ['grupo' => 'Nacional', 'norma' => 'Ley 2335 de 2023', 'anio' => '2023', 'descripcion' => 'Disposiciones sobre las estadísticas oficiales y el Sistema Estadístico Nacional (SEN).', 'enlace' => '', 'orden' => 4],
                ['grupo' => 'Nacional', 'norma' => 'Decreto 2404 de 2019', 'anio' => '2019', 'descripcion' => 'Reglamenta el SEN y define las obligaciones de sus miembros.', 'enlace' => '', 'orden' => 5],
                ['grupo' => 'Nacional', 'norma' => 'Decreto 454 de 2020', 'anio' => '2020', 'descripcion' => 'Incorpora la política de gestión de información estadística al MIPG.', 'enlace' => '', 'orden' => 6],
                ['grupo' => 'Nacional', 'norma' => 'Resolución 2337 de 2023', 'anio' => '2023', 'descripcion' => 'Adopta el Plan Estadístico Nacional (PEN) 2023-2027.', 'enlace' => '', 'orden' => 7],
                ['grupo' => 'Nacional', 'norma' => 'Resolución 1118 de 2020', 'anio' => '2020', 'descripcion' => 'Expide la norma técnica de calidad NTC PE 1000:2020.', 'enlace' => '', 'orden' => 8],
            ],
            'inventario' => [
                ['titulo' => 'Operaciones estadísticas', 'conteo' => null, 'detalle' => '', 'orden' => 1],
                ['titulo' => 'Registros administrativos', 'conteo' => null, 'detalle' => '', 'orden' => 2],
                ['titulo' => 'Demanda de información', 'conteo' => null, 'detalle' => '', 'orden' => 3],
            ],
            'sicode_texto' => 'Consultar SICODE — DANE',
            'sicode_url' => 'https://inventariosen.dane.gov.co/ooee/consulta_ooee',
            'gobernanza_titulo' => 'Comité técnico del SIID',
            'gobernanza_intro' => 'Instancia de trabajo permanente de las entidades que conforman el SIID.',
            'gobernanza_fuente' => 'Fuente: I-PE-04 — Instructivo para el desarrollo del Plan Estadístico Departamental',
            'gobernanza_caja_titulo' => 'Acto de creación, integrantes y sesiones',
            'gobernanza_caja_texto' => 'Por confirmar con la GIEE.',
            'icet_visible' => true,
            'icet_titulo' => 'ICET — Capacidad estadística territorial',
            'icet_anio_base' => 2023,
            'icet_anio_comparado' => 2024,
            'icet_fuente' => 'Fuente: DANE, Boletín técnico ICET 2024 (26-05-2026), Tabla 11. Gris: 2023 · Verde: 2024.',
            'icet_boletin_url' => 'https://www.dane.gov.co/files/operaciones/ICET/bol-ICET-2024.pdf',
            'icet_figuras' => [
                ['indicador' => 'ICET', 'valor_base' => 54, 'valor_comparado' => 58],
                ['indicador' => 'Entorno institucional', 'valor_base' => 76, 'valor_comparado' => 69],
                ['indicador' => 'Infraestructura', 'valor_base' => 63, 'valor_comparado' => 63],
                ['indicador' => 'Metodología estadística', 'valor_base' => 51, 'valor_comparado' => 56],
                ['indicador' => 'Accesibilidad y uso', 'valor_base' => 26, 'valor_comparado' => 46],
            ],
            'enlaces_titulo' => 'Enlaces de interés',
            'enlaces_subtitulo' => 'Sistema Estadístico Nacional',
            'enlaces' => $this->enlaces(),
            'mostrar_pendientes' => true,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function enlaces(): array
    {
        $logos = [
            'https://www.sen.gov.co/' => $this->copiarLogo('sen.png'),
            'https://www.dane.gov.co/' => $this->copiarLogo('dane.svg'),
        ];

        $tiles = [
            ['nombre' => 'SEN — Sistema Estadístico Nacional', 'url' => 'https://www.sen.gov.co/', 'orden' => 1],
            ['nombre' => 'DANE — Departamento Administrativo Nacional de Estadística', 'url' => 'https://www.dane.gov.co/', 'orden' => 2],
            ['nombre' => 'Plan Estadístico Nacional 2023-2027', 'url' => self::PEN, 'orden' => 3],
            ['nombre' => 'Visor ICET — DANE', 'url' => 'https://sitios.dane.gov.co/VisorICET', 'orden' => 4],
            ['nombre' => 'Datos Abiertos Colombia', 'url' => 'https://www.datos.gov.co/', 'orden' => 5],
            ['nombre' => 'TerriData — DNP', 'url' => 'https://terridata.dnp.gov.co/', 'orden' => 6],
        ];

        $validos = [];

        foreach ($tiles as $tile) {
            if (! $this->responde($tile['url'])) {
                continue;
            }

            $validos[] = [
                'nombre' => $tile['nombre'],
                'url' => $tile['url'],
                'logo' => $logos[$tile['url']] ?? null,
                'orden' => $tile['orden'],
                'visible' => true,
            ];
        }

        return $validos;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function documentos(): array
    {
        return [
            ['tipo' => 'Plan Estadístico', 'titulo' => 'I-PE-04 — Instructivo para el desarrollo del Plan Estadístico Departamental', 'fecha' => '2024-03-04', 'resumen' => 'Versión 01 · 43 páginas', 'enlace' => self::INSTRUCTIVO, 'es_ejemplo' => false, 'orden' => 100],
            ['tipo' => 'Plan Estadístico', 'titulo' => 'Anexo 1 — Plan de acción', 'fecha' => '2024-03-04', 'resumen' => 'Incluido en el I-PE-04', 'enlace' => self::INSTRUCTIVO, 'es_ejemplo' => false, 'orden' => 110],
            ['tipo' => 'Plan Estadístico', 'titulo' => 'Anexo 2 — Batería de indicadores', 'fecha' => '2024-03-04', 'resumen' => 'Incluido en el I-PE-04', 'enlace' => self::INSTRUCTIVO, 'es_ejemplo' => false, 'orden' => 120],
            ['tipo' => 'Plan Estadístico', 'titulo' => 'Metodología para el desarrollo de planes estadísticos', 'fecha' => '2020-10-01', 'resumen' => 'DANE · octubre 2020', 'enlace' => self::METODOLOGIA, 'es_ejemplo' => false, 'orden' => 130],
            ['tipo' => 'Plan Estadístico', 'titulo' => 'Plan Estadístico Nacional (PEN) 2023-2027', 'fecha' => '2023-01-01', 'resumen' => 'DANE · Resolución 2337 de 2023', 'enlace' => self::PEN, 'es_ejemplo' => false, 'orden' => 140],
            ['tipo' => 'Plan Estadístico', 'titulo' => 'Informes de avance y presentaciones', 'fecha' => '2024-03-04', 'resumen' => 'Por confirmar con la GIEE', 'enlace' => null, 'es_ejemplo' => false, 'orden' => 150],
        ];
    }
}
