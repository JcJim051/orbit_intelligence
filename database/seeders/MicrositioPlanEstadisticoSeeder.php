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
    private const PEN = 'http://sen.gov.co/conozca-el-sen/instrumentos/planificacion-articulacion-estadistica/plan-estadistico-nacional-2023-2027';

    private const PDF = 'micrositio/plan-estadistico/documentos/plan-estadistico-territorial-meta-pet-2026-2028.pdf';

    private const PAGINA_PET = 'https://meta.gov.co/pagina/plan-estadistico-territorial-del-meta/125';

    public function run(): void
    {
        $this->copiarImagen();
        $this->copiarPdf();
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
            $plan = MicrositioPlanEstadistico::query()->create($semilla);
            $this->clavesActualizadas = array_keys($semilla);
            $this->agregarEnlaceOficial($plan);
            $this->completarInventario($plan);

            return $plan->fresh() ?? $plan;
        }

        $anterior = $this->semillaAnterior();
        $cambios = [];

        foreach ($semilla as $clave => $valor) {
            $actual = $plan->getAttribute($clave);

            if ($this->igual($actual, $valor)) {
                continue;
            }

            $reemplazable = $this->ausente($actual) || (array_key_exists($clave, $anterior) && $this->igual($actual, $anterior[$clave]));

            if ($reemplazable) {
                $cambios[$clave] = $valor;
            }
        }

        $this->clavesActualizadas = array_keys($cambios);

        if ($cambios !== []) {
            $plan->update($cambios);
        }

        $this->agregarEnlaceOficial($plan);
        $this->completarInventario($plan);

        return $plan->fresh() ?? $plan;
    }

    /** @var list<string> */
    private array $clavesActualizadas = [];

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

        foreach ($this->clavesActualizadas as $clave) {
            $atributos[$clave] = $actuales[$clave] ?? null;
            $cambio = true;
        }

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

    private function igual(mixed $actual, mixed $esperado): bool
    {
        if (is_array($actual) || is_array($esperado)) {
            return json_encode($actual) === json_encode($esperado);
        }

        return $actual == $esperado;
    }

    private function agregarEnlaceOficial(MicrositioPlanEstadistico $plan): void
    {
        $url = self::PAGINA_PET;

        if (! $this->responde($url)) {
            return;
        }

        $enlaces = is_array($plan->enlaces) ? $plan->enlaces : [];

        foreach ($enlaces as $enlace) {
            if (($enlace['url'] ?? '') === $url) {
                return;
            }
        }

        $enlaces[] = [
            'nombre' => 'Página oficial del PET — Gobernación del Meta',
            'url' => $url,
            'logo' => null,
            'orden' => 7,
            'visible' => true,
        ];
        $plan->update(['enlaces' => array_values($enlaces)]);
        $this->clavesActualizadas[] = 'enlaces';
    }

    private function copiarPdf(): void
    {
        $destino = storage_path('app/public/'.self::PDF);
        $origen = database_path('seeders/files/plan-estadistico-territorial-meta-pet-2026-2028.pdf');

        if (! is_file($origen) || is_file($destino)) {
            return;
        }

        if (! is_dir(dirname($destino))) {
            mkdir(dirname($destino), 0755, true);
        }

        copy($origen, $destino);
    }

    /**
     * Valores de la semilla anterior. Si el campo sigue igual, se puede reemplazar.
     *
     * @return array<string, mixed>
     */
    private function semillaAnterior(): array
    {
        return [
            'hero_titulo' => 'Plan Estadístico Departamental del Meta',
            'hero_enfasis' => 'Departamental',
            'hero_definicion' => 'Conocer el territorio para decidir mejor: 29 municipios, una sola hoja de ruta estadística.',
            'documento_titulo' => 'Documento de formulación del PET — Plan Estadístico Departamental del Meta',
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
            'gobernanza_intro' => 'Instancia de trabajo permanente de las entidades que conforman el SIID.',
            'gobernanza_fuente' => 'Fuente: I-PE-04 — Instructivo para el desarrollo del Plan Estadístico Departamental',
            'gobernanza_caja_titulo' => 'Acto de creación, integrantes y sesiones',
            'gobernanza_caja_texto' => 'Por confirmar con la GIEE.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function semilla(): array
    {
        return [
            'hero_titulo' => 'Plan Estadístico Territorial del Meta 2026–2028',
            'hero_eyebrow' => 'Sistema Integral de Información Departamental · SIID',
            'hero_enfasis' => '2026–2028',
            'hero_definicion' => 'Primer plan estadístico del Meta: ordena, documenta y fortalece la información estadística departamental para decidir con evidencia.',
            'hero_imagen_path' => MicrositioPlanEstadistico::IMAGEN_RESPALDO,
            'hero_imagen_alt' => 'Atardecer llanero en el río Meta',
            'hero_credito' => 'Foto: «Atardecer llanero río Meta 01» · Jairo Alexis Torres Daza 22 · CC BY-SA 4.0 · Wikimedia Commons',
            'mostrar_mapa' => true,
            'documento_etiqueta' => 'Documento destacado',
            'documento_titulo' => 'Plan Estadístico Territorial del Meta (PET) 2026–2028',
            'documento_aprobacion' => 'Aprobado por el DANE',
            'documento_detalle' => 'Elaborado por el DAPD — Gerencia de Información y Estudios Económicos · Publicado en noviembre de 2026',
            'documento_archivo_path' => self::PDF,
            'documento_nombre_archivo' => 'plan-estadistico-territorial-meta-pet-2026-2028.pdf',
            'fases_titulo' => 'Metodología · Las cuatro fases del plan',
            'fases_fuente' => 'PET 2026–2028, p. 23. Metodología DANE-DIRPEN 2020.',
            'fases' => [
                ['titulo' => 'Formulación', 'descripcion' => '31 actores · 16 mesas técnicas · agosto 2025 – octubre 2026', 'orden' => 1],
                ['titulo' => 'Implementación', 'descripcion' => '', 'orden' => 2],
                ['titulo' => 'Seguimiento', 'descripcion' => '', 'orden' => 3],
                ['titulo' => 'Evaluación', 'descripcion' => '', 'orden' => 4],
            ],
            'tarjetas' => [
                ['clave' => 'diagnostico', 'numero' => '02', 'titulo' => 'Diagnóstico', 'orden' => 2, 'visible' => true],
                ['clave' => 'inventario', 'numero' => '03', 'titulo' => 'Inventario de información estadística', 'orden' => 3, 'visible' => true],
                ['clave' => 'accion', 'numero' => '04', 'titulo' => 'Plan de acción 2026–2028', 'orden' => 4, 'visible' => true],
                ['clave' => 'marco', 'numero' => '05', 'titulo' => 'Marco jurídico', 'orden' => 5, 'visible' => true],
                ['clave' => 'documentos', 'numero' => '06', 'titulo' => 'Documentos', 'orden' => 6, 'visible' => true],
                ['clave' => 'comite', 'numero' => '07', 'titulo' => 'Comité interinstitucional de gestión de información', 'orden' => 7, 'visible' => true],
                ['clave' => 'icet', 'numero' => '08', 'titulo' => 'ICET — Capacidad estadística territorial', 'orden' => 8, 'visible' => true],
            ],
            'diagnostico_items' => [
                ['numero' => '1', 'titulo' => 'Problema central', 'texto' => 'La débil gestión y articulación de la información estadística del departamento del Meta para responder de manera oportuna, confiable, pertinente y estandarizada a las necesidades de información para la toma de decisiones.', 'orden' => 1],
                ['numero' => '2', 'titulo' => '149 indicadores propios', 'texto' => '63 % con desagregación departamental y municipal.', 'orden' => 2],
                ['numero' => '3', 'titulo' => 'Registros administrativos', 'texto' => 'Los RRAA no se aprovechan para generar estadísticas.', 'orden' => 3],
                ['numero' => '4', 'titulo' => 'Aprovechamiento de RRAA', 'texto' => 'ICET: 0 en el Meta frente a 41 en el promedio nacional.', 'orden' => 4],
            ],
            'diagnostico_caja_titulo' => '',
            'diagnostico_caja_texto' => '',
            'diagnostico_fuente' => 'PET 2026–2028',
            'diagnostico_archivo_path' => self::PDF,
            'diagnostico_nombre_archivo' => 'plan-estadistico-territorial-meta-pet-2026-2028.pdf',
            'normas_fuente' => 'PET 2026–2028, p. 15 y 40–41.',
            'normas' => [
                ['grupo' => 'Departamental', 'norma' => 'Ordenanza 1277 de 2024', 'anio' => '2024', 'descripcion' => 'Crea el Sistema Integral de Información Estadística y dicta otras disposiciones.', 'enlace' => '', 'orden' => 1],
                ['grupo' => 'Departamental', 'norma' => 'Resolución 092 de 2025', 'anio' => '2025', 'descripcion' => 'Reglamenta el funcionamiento del SIID y las instancias de coordinación.', 'enlace' => '', 'orden' => 2],
                ['grupo' => 'Departamental', 'norma' => 'Ordenanza 652 de 2008', 'anio' => '2008', 'descripcion' => 'Antecedente — Crea el Sistema Integral de Información Departamental (SIID), instancia de apoyo a la coordinación de la actividad estadística del Meta.', 'enlace' => '', 'orden' => 3],
                ['grupo' => 'Departamental', 'norma' => 'Ordenanza 744 de 2010', 'anio' => '2010', 'descripcion' => 'Antecedente — Modifica la Ordenanza 652 de 2008.', 'enlace' => '', 'orden' => 4],
                ['grupo' => 'Departamental', 'norma' => 'Acto de adopción del Plan Estadístico Territorial', 'anio' => '', 'descripcion' => '', 'enlace' => '', 'orden' => 5],
                ['grupo' => 'Nacional', 'norma' => 'Ley 2335 de 2023', 'anio' => '2023', 'descripcion' => 'Disposiciones sobre las estadísticas oficiales y el Sistema Estadístico Nacional (SEN).', 'enlace' => '', 'orden' => 4],
                ['grupo' => 'Nacional', 'norma' => 'Decreto 2404 de 2019', 'anio' => '2019', 'descripcion' => 'Reglamenta el SEN y define las obligaciones de sus miembros.', 'enlace' => '', 'orden' => 5],
                ['grupo' => 'Nacional', 'norma' => 'Decreto 454 de 2020', 'anio' => '2020', 'descripcion' => 'Incorpora la política de gestión de información estadística al MIPG.', 'enlace' => '', 'orden' => 6],
                ['grupo' => 'Nacional', 'norma' => 'Resolución 2337 de 2023', 'anio' => '2023', 'descripcion' => 'Adopta el Plan Estadístico Nacional (PEN) 2023-2027.', 'enlace' => '', 'orden' => 7],
                ['grupo' => 'Nacional', 'norma' => 'Resolución 1118 de 2020', 'anio' => '2020', 'descripcion' => 'Expide la norma técnica de calidad NTC PE 1000:2020.', 'enlace' => '', 'orden' => 8],
            ],
            'inventario' => $this->inventarioSemilla(),
            'plan_lineas' => [
                ['numero' => '1', 'titulo' => 'Cultura y capacidades', 'texto' => '', 'orden' => 1],
                ['numero' => '2', 'titulo' => 'Articulación del ecosistema', 'texto' => '', 'orden' => 2],
                ['numero' => '3', 'titulo' => 'Producción y calidad', 'texto' => '', 'orden' => 3],
                ['numero' => '4', 'titulo' => 'Información para decidir y fortalecer el SIID', 'texto' => '', 'orden' => 4],
            ],
            'plan_resumen' => '3 objetivos específicos · 7 estrategias · 21 acciones',
            'plan_bpin' => 'Proyecto BPIN 2024005500096 — $600 millones (2027)',
            'sicode_texto' => 'Consultar SICODE — DANE',
            'sicode_url' => 'https://inventariosen.dane.gov.co/ooee/consulta_ooee',
            'gobernanza_titulo' => 'Comité interinstitucional de gestión de información',
            'gobernanza_intro' => 'Sesión anual de seguimiento del PET (p. 50).',
            'gobernanza_fuente' => 'PET 2026–2028, p. 50.',
            'gobernanza_caja_titulo' => 'Acto e integrantes',
            'gobernanza_caja_texto' => '',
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
            'documentos_por_pagina' => 4,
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
            ['nombre' => 'Página oficial del PET — Gobernación del Meta', 'url' => self::PAGINA_PET, 'orden' => 7],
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
        $archivo = '/storage/'.self::PDF;

        return [
            ['tipo' => 'Plan Estadístico', 'titulo' => 'Plan Estadístico Territorial del Meta (PET) 2026–2028', 'fecha' => '2026-11-01', 'resumen' => 'Documento técnico · noviembre de 2026', 'enlace' => $archivo, 'es_ejemplo' => false, 'orden' => 10],
            ['tipo' => 'Plan Estadístico', 'titulo' => 'Anexo 1 — Inventario de indicadores propios y de uso', 'fecha' => '2026-11-01', 'resumen' => '149 indicadores · incluido en el PET', 'enlace' => $archivo, 'es_ejemplo' => false, 'orden' => 11],
            ['tipo' => 'Plan Estadístico', 'titulo' => 'Anexo 2 — Inventario de operaciones estadísticas', 'fecha' => '2026-11-01', 'resumen' => 'Incluido en el PET', 'enlace' => $archivo, 'es_ejemplo' => false, 'orden' => 12],
            ['tipo' => 'Plan Estadístico', 'titulo' => 'Anexo 3 — Inventario de registros administrativos', 'fecha' => '2026-11-01', 'resumen' => '72 registros · incluido en el PET', 'enlace' => $archivo, 'es_ejemplo' => false, 'orden' => 13],
            ['tipo' => 'Plan Estadístico', 'titulo' => 'Anexo 4 — Indicadores de otros actores', 'fecha' => '2026-11-01', 'resumen' => 'Incluido en el PET', 'enlace' => $archivo, 'es_ejemplo' => false, 'orden' => 14],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function inventarioSemilla(): array
    {
        return [
            ['titulo' => 'Operaciones estadísticas', 'conteo' => 8, 'detalle' => "Instituto de Turismo del Meta — Ocupación hotelera\nInstituto de Turismo del Meta — Flujo de visitantes\nInstituto de Turismo del Meta — Gasto e impacto económico\nInstituto de Turismo del Meta — Percepción y sostenibilidad turística\nInstituto de Turismo del Meta — Oferta gastronómica\nInstituto de Turismo del Meta — Prevención ESCNNA\nHospital Departamental de Villavicencio — Gestión hospitalaria\nSecretaría de Competitividad y Desarrollo Económico — Impacto económico de eventos", 'fuente' => 'PET 2026–2028, p. 30 y anexo 2', 'orden' => 1],
            ['titulo' => 'Registros administrativos', 'conteo' => 72, 'detalle' => '', 'fuente' => 'PET 2026–2028, p. 31–33 y anexo 3', 'orden' => 2, 'registros' => $this->registrosAdministrativos()],
            [
                'titulo' => 'Demandas de información insatisfechas',
                'conteo' => 39,
                'detalle' => '',
                'fuente' => 'PET 2026–2028, p. 34–36',
                'orden' => 3,
                'resumen' => 'En el diagnóstico del PET se identificaron 39 demandas de información inicialmente insatisfechas, reportadas por los usuarios del Ecosistema de Actores. El 52 % cuenta con una fuente potencial de información y el 48 % continúa insatisfecha. Dentro de este último grupo, el 18 % no cuenta con una fuente potencial identificada.',
                'nota' => 'Listado detallado pendiente de publicar',
                'cuellos' => [
                    ['texto' => 'Insuficiente desagregación territorial', 'orden' => 1],
                    ['texto' => 'Disponibilidad parcial de información estadística', 'orden' => 2],
                    ['texto' => 'Diferencias entre la información solicitada y los indicadores existentes', 'orden' => 3],
                    ['texto' => 'Limitaciones en la continuidad y oportunidad de los datos', 'orden' => 4],
                    ['texto' => 'Dificultades de acceso y aprovechamiento de fuentes existentes', 'orden' => 5],
                    ['texto' => 'Necesidades de información que requieren desarrollo estadístico específico', 'orden' => 6],
                ],
                'registros' => [],
            ],
        ];
    }

    /**
     * @return list<array{codigo: string, nombre: string, area: string, tema: string, entidad: string, orden: int}>
     */
    private function registrosAdministrativos(): array
    {
        /** @var list<array{item: int, codigo: string, area: string, tema: string, nombre: string, entidad: string}> $filas */
        $filas = require database_path('seeders/data/anexo3_rraa.php');

        if (count($filas) !== 72) {
            throw new \RuntimeException('El anexo 3 debe traer 72 registros administrativos; se leyeron '.count($filas).'.');
        }

        return array_map(fn (array $fila): array => [
            'codigo' => $fila['codigo'],
            'nombre' => $fila['nombre'],
            'area' => $fila['area'],
            'tema' => $fila['tema'],
            'entidad' => $fila['entidad'],
            'orden' => $fila['item'],
        ], $filas);
    }

    private function completarInventario(MicrositioPlanEstadistico $plan): void
    {
        $items = is_array($plan->inventario) ? $plan->inventario : [];
        $cambio = false;

        foreach ($items as $indice => $item) {
            if (! is_array($item)) {
                continue;
            }

            $titulo = mb_strtolower((string) ($item['titulo'] ?? ''));

            if (str_contains($titulo, 'registro') && str_contains($titulo, 'administrativ')) {
                $registros = $item['registros'] ?? [];
                $detalle = trim((string) ($item['detalle'] ?? ''));

                if (($registros === [] || $registros === null) && $detalle === '') {
                    $items[$indice]['registros'] = $this->registrosAdministrativos();
                    $cambio = true;
                }
            }

            if (! str_contains($titulo, 'demanda')) {
                continue;
            }

            if (trim((string) ($item['resumen'] ?? '')) === '') {
                $items[$indice]['resumen'] = 'En el diagnóstico del PET se identificaron 39 demandas de información inicialmente insatisfechas, reportadas por los usuarios del Ecosistema de Actores. El 52 % cuenta con una fuente potencial de información y el 48 % continúa insatisfecha. Dentro de este último grupo, el 18 % no cuenta con una fuente potencial identificada.';
                $cambio = true;
            }

            if (trim((string) ($item['nota'] ?? '')) === '') {
                $items[$indice]['nota'] = 'Listado detallado pendiente de publicar';
                $cambio = true;
            }

            if (($item['cuellos'] ?? []) === []) {
                $items[$indice]['cuellos'] = [
                    ['texto' => 'Insuficiente desagregación territorial', 'orden' => 1],
                    ['texto' => 'Disponibilidad parcial de información estadística', 'orden' => 2],
                    ['texto' => 'Diferencias entre la información solicitada y los indicadores existentes', 'orden' => 3],
                    ['texto' => 'Limitaciones en la continuidad y oportunidad de los datos', 'orden' => 4],
                    ['texto' => 'Dificultades de acceso y aprovechamiento de fuentes existentes', 'orden' => 5],
                    ['texto' => 'Necesidades de información que requieren desarrollo estadístico específico', 'orden' => 6],
                ];
                $cambio = true;
            }

            if (! array_key_exists('registros', $items[$indice]) || ! is_array($items[$indice]['registros'])) {
                $items[$indice]['registros'] = [];
                $cambio = true;
            }
        }

        if (! $cambio) {
            return;
        }

        $plan->update(['inventario' => array_values($items)]);

        if (! in_array('inventario', $this->clavesActualizadas, true)) {
            $this->clavesActualizadas[] = 'inventario';
        }
    }
}
