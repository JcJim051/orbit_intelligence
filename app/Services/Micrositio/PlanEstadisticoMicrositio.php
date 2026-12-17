<?php

namespace App\Services\Micrositio;

use Illuminate\Support\Facades\Storage;

class PlanEstadisticoMicrositio
{
    public function __construct(private readonly PublicadorMicrositio $publicador) {}

    /**
     * @param  list<array<string, mixed>>  $publicaciones
     * @return array<string, mixed>
     */
    public function presentar(bool $preview, array $publicaciones, string $busqueda = '', int $pagina = 1): array
    {
        $atributos = $this->atributos($preview);
        $mostrar = (bool) ($atributos['mostrar_pendientes'] ?? true);
        $documento = $this->acciones(
            is_string($atributos['documento_archivo_path'] ?? null) ? $atributos['documento_archivo_path'] : null,
            $atributos['documento_enlace'] ?? null,
            'documento',
            $preview,
        );
        $diagnosticoArchivo = $this->acciones(
            is_string($atributos['diagnostico_archivo_path'] ?? null) ? $atributos['diagnostico_archivo_path'] : null,
            $atributos['diagnostico_enlace'] ?? null,
            'diagnostico',
            $preview,
        );
        $titulo = $this->texto($atributos['hero_titulo'] ?? '', $mostrar) ?? 'Plan Estadístico';
        $enfasis = $this->texto($atributos['hero_enfasis'] ?? '', false);

        return [
            'titulo_pagina' => $titulo,
            'mostrar_pendientes' => $mostrar,
            'mensaje_documentos' => 'Todavía no hay documentos publicados en este plan.',
            'hero' => [
                'titulo' => $titulo,
                'titulo_html' => $this->tituloConEnfasis($titulo, $enfasis),
                'eyebrow' => $this->texto($atributos['hero_eyebrow'] ?? '', $mostrar),
                'subtitulo' => $this->texto($atributos['hero_definicion'] ?? '', $mostrar),
                'imagen' => $this->imagen(is_string($atributos['hero_imagen_path'] ?? null) ? $atributos['hero_imagen_path'] : null),
                'alt' => $this->texto($atributos['hero_imagen_alt'] ?? '', false) ?? $titulo,
                'credito' => $this->texto($atributos['hero_credito'] ?? '', false),
                'mapa' => (bool) ($atributos['mostrar_mapa'] ?? true),
            ],
            'documento' => [
                'etiqueta' => $this->rotulo(
                    $this->texto($atributos['documento_etiqueta'] ?? '', false),
                    $this->texto($atributos['documento_aprobacion'] ?? '', false),
                ),
                'titulo' => $this->texto($atributos['documento_titulo'] ?? '', $mostrar),
                'detalle' => $this->texto($atributos['documento_detalle'] ?? '', false),
                'fecha' => $this->fecha(is_string($atributos['documento_fecha'] ?? null) ? $atributos['documento_fecha'] : null, $mostrar),
                'enlace' => $documento['ver'] === null && $documento['descarga'] === null ? ($mostrar ? '[PENDIENTE]' : null) : null,
                'acciones' => $documento,
            ],
            'fases' => [
                'titulo' => $this->texto($atributos['fases_titulo'] ?? '', $mostrar),
                'fuente' => $this->texto($atributos['fases_fuente'] ?? '', $mostrar),
                'items' => $this->fases(is_array($atributos['fases'] ?? null) ? $atributos['fases'] : [], $mostrar),
            ],
            'video' => $this->video($atributos, $mostrar),
            'tarjetas' => $this->tarjetas($atributos, $mostrar, $publicaciones, $diagnosticoArchivo, $preview, $busqueda, $pagina),
            'enlaces' => [
                'titulo' => $this->texto($atributos['enlaces_titulo'] ?? '', false),
                'subtitulo' => $this->texto($atributos['enlaces_subtitulo'] ?? '', false),
                'items' => $this->enlaces(is_array($atributos['enlaces'] ?? null) ? $atributos['enlaces'] : []),
            ],
            'hay_visor' => (bool) ($documento['ver']['previa'] ?? false) || (bool) ($diagnosticoArchivo['ver']['previa'] ?? false) || $this->hayPreviaPublicaciones($publicaciones),
        ];
    }

    /**
     * @return array{path: string, nombre: string}|null
     */
    public function archivoPublico(bool $preview, string $cual): ?array
    {
        if (! in_array($cual, ['documento', 'diagnostico'], true)) {
            return null;
        }

        $atributos = $this->atributos($preview);
        $path = $atributos[$cual.'_archivo_path'] ?? null;

        if (! is_string($path) || ! $this->rutaLocal($path)) {
            return null;
        }

        $nombre = $atributos[$cual.'_nombre_archivo'] ?? basename($path);

        return [
            'path' => $path,
            'nombre' => basename(is_string($nombre) && $nombre !== '' ? $nombre : basename($path)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function atributos(bool $preview): array
    {
        $registros = $preview
            ? $this->publicador->registrosBorrador('plan_estadistico')
            : $this->publicador->registrosPublicados('plan_estadistico');

        return $registros[0]['atributos'] ?? [];
    }

    /**
     * @param  array<string, mixed>  $atributos
     * @param  list<array<string, mixed>>  $publicaciones
     * @param  array{ver: ?array<string, mixed>, descarga: ?array<string, mixed>}  $diagnosticoArchivo
     * @return list<array<string, mixed>>
     */
    private function tarjetas(array $atributos, bool $mostrar, array $publicaciones, array $diagnosticoArchivo, bool $preview, string $busqueda, int $pagina): array
    {
        $definidas = $this->ordenar(is_array($atributos['tarjetas'] ?? null) ? $atributos['tarjetas'] : []);

        if ($definidas === []) {
            $definidas = [
                ['clave' => 'diagnostico', 'numero' => '02', 'titulo' => 'Diagnóstico', 'orden' => 2, 'visible' => true],
                ['clave' => 'inventario', 'numero' => '03', 'titulo' => 'Inventario de información estadística', 'orden' => 3, 'visible' => true],
                ['clave' => 'accion', 'numero' => '04', 'titulo' => 'Plan de acción 2026–2028', 'orden' => 4, 'visible' => true],
                ['clave' => 'marco', 'numero' => '05', 'titulo' => 'Marco jurídico', 'orden' => 5, 'visible' => true],
                ['clave' => 'documentos', 'numero' => '06', 'titulo' => 'Documentos', 'orden' => 6, 'visible' => true],
                ['clave' => 'comite', 'numero' => '07', 'titulo' => 'Comité interinstitucional de gestión de información', 'orden' => 7, 'visible' => true],
                ['clave' => 'icet', 'numero' => '08', 'titulo' => 'ICET — Capacidad estadística territorial', 'orden' => 8, 'visible' => true],
            ];
        }

        $tarjetas = [];

        foreach ($definidas as $tarjeta) {
            if (array_key_exists('visible', $tarjeta) && ! $tarjeta['visible']) {
                continue;
            }

            $clave = (string) ($tarjeta['clave'] ?? '');
            $contenido = $this->contenidoTarjeta($clave, $atributos, $mostrar, $publicaciones, $diagnosticoArchivo, $preview, $busqueda, $pagina);

            if ($contenido === null) {
                continue;
            }

            $tarjetas[] = [
                'clave' => $clave,
                'numero' => (string) ($tarjeta['numero'] ?? ''),
                'titulo' => $this->texto($tarjeta['titulo'] ?? '', $mostrar) ?? '',
                'ancho' => $clave === 'accion' ? 12 : (in_array($clave, ['marco', 'icet'], true) ? 7 : (in_array($clave, ['documentos', 'comite'], true) ? 5 : 6)),
                'oscura' => $clave === 'icet',
                'contenido' => $contenido,
            ];
        }

        return $tarjetas;
    }

    /**
     * @param  array<string, mixed>  $atributos
     * @param  list<array<string, mixed>>  $publicaciones
     * @param  array{ver: ?array<string, mixed>, descarga: ?array<string, mixed>}  $diagnosticoArchivo
     * @return array<string, mixed>|null
     */
    private function contenidoTarjeta(string $clave, array $atributos, bool $mostrar, array $publicaciones, array $diagnosticoArchivo, bool $preview, string $busqueda, int $pagina): ?array
    {
        return match ($clave) {
            'diagnostico' => [
                'items' => $this->items(is_array($atributos['diagnostico_items'] ?? null) ? $atributos['diagnostico_items'] : [], $mostrar),
                'caja_titulo' => $this->texto($atributos['diagnostico_caja_titulo'] ?? '', $mostrar),
                'caja_texto' => $this->texto($atributos['diagnostico_caja_texto'] ?? '', $mostrar),
                'fuente' => $this->texto($atributos['diagnostico_fuente'] ?? '', $mostrar),
                'texto' => $this->texto($atributos['diagnostico_texto'] ?? '', $mostrar),
                'archivo' => $diagnosticoArchivo['ver'] === null ? ($mostrar ? '[PENDIENTE]' : null) : null,
                'acciones' => $diagnosticoArchivo,
            ],
            'inventario' => [
                'items' => $this->inventario(is_array($atributos['inventario'] ?? null) ? $atributos['inventario'] : [], $mostrar),
                'sicode' => $this->enlaceConTexto($atributos['sicode_url'] ?? null, $atributos['sicode_texto'] ?? null),
            ],
            'accion' => [
                'lineas' => $this->items(is_array($atributos['plan_lineas'] ?? null) ? $atributos['plan_lineas'] : [], $mostrar),
                'resumen' => $this->texto($atributos['plan_resumen'] ?? '', $mostrar),
                'bpin' => $this->texto($atributos['plan_bpin'] ?? '', $mostrar),
            ],
            'marco' => [
                'grupos' => $this->normas(is_array($atributos['normas'] ?? null) ? $atributos['normas'] : [], $mostrar),
                'fuente' => $this->texto($atributos['normas_fuente'] ?? '', $mostrar),
            ],
            'documentos' => $this->paginaDocumentos($publicaciones, $busqueda, $pagina, (int) ($atributos['documentos_por_pagina'] ?? 4), $preview),
            'comite' => [
                'intro' => $this->texto($atributos['gobernanza_intro'] ?? '', $mostrar),
                'fuente' => $this->texto($atributos['gobernanza_fuente'] ?? '', $mostrar),
                'caja_titulo' => $this->texto($atributos['gobernanza_caja_titulo'] ?? '', $mostrar),
                'caja_texto' => $this->texto($atributos['gobernanza_caja_texto'] ?? '', $mostrar),
                'acto' => $this->texto($atributos['gobernanza_acto'] ?? '', $mostrar),
                'miembros' => $this->texto($atributos['gobernanza_miembros'] ?? '', $mostrar),
            ],
            'icet' => $this->icet($atributos, $mostrar),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $atributos
     * @return array<string, mixed>|null
     */
    private function video(array $atributos, bool $mostrar): ?array
    {
        $embed = $this->embed(is_string($atributos['video_url'] ?? null) ? $atributos['video_url'] : null);
        $archivo = $this->medioPublico(is_string($atributos['video_archivo_path'] ?? null) ? $atributos['video_archivo_path'] : null);

        if ($embed === null && $archivo === null) {
            return null;
        }

        return [
            'titulo' => $this->texto($atributos['video_titulo'] ?? '', $mostrar),
            'descripcion' => $this->texto($atributos['video_descripcion'] ?? '', $mostrar),
            'embed' => $embed,
            'archivo' => $archivo,
            'poster' => $this->imagen(is_string($atributos['video_poster_path'] ?? null) ? $atributos['video_poster_path'] : null),
            'pie' => $this->texto($atributos['video_pie'] ?? '', $mostrar),
        ];
    }

    /**
     * @param  array<string, mixed>  $atributos
     * @return array<string, mixed>|null
     */
    private function icet(array $atributos, bool $mostrar): ?array
    {
        if (! (bool) ($atributos['icet_visible'] ?? true)) {
            return null;
        }

        $figuras = [];
        $principal = null;

        foreach (is_array($atributos['icet_figuras'] ?? null) ? $atributos['icet_figuras'] : [] as $figura) {
            if (! is_array($figura)) {
                continue;
            }

            $indicador = $this->texto($figura['indicador'] ?? '', $mostrar);
            $base = is_numeric($figura['valor_base'] ?? null) ? (int) $figura['valor_base'] : null;
            $comparado = is_numeric($figura['valor_comparado'] ?? null) ? (int) $figura['valor_comparado'] : null;

            if ($indicador === null) {
                continue;
            }

            $fila = ['indicador' => $indicador, 'base' => $base, 'comparado' => $comparado];

            if (mb_strtoupper($indicador) === 'ICET') {
                $principal = $fila;

                continue;
            }

            $figuras[] = $fila;
        }

        $delta = null;

        if ($principal !== null && $principal['base'] !== null && $principal['comparado'] !== null) {
            $diferencia = $principal['comparado'] - $principal['base'];
            $delta = ($diferencia > 0 ? '+' : '').$diferencia;
        }

        return [
            'base' => $principal['base'] ?? null,
            'comparado' => $principal['comparado'] ?? null,
            'delta' => $delta,
            'anio_base' => $atributos['icet_anio_base'] ?? null,
            'anio_comparado' => $atributos['icet_anio_comparado'] ?? null,
            'figuras' => $figuras,
            'fuente' => $this->texto($atributos['icet_fuente'] ?? '', $mostrar),
            'boletin' => $this->urlPublica($atributos['icet_boletin_url'] ?? null),
            'visor' => $this->enlaceConTexto($atributos['icet_enlace'] ?? null, $atributos['icet_enlace_texto'] ?? null),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return list<array{numero: string, titulo: string, texto: ?string}>
     */
    private function items(array $filas, bool $mostrar): array
    {
        $items = [];

        foreach ($this->ordenar($filas) as $indice => $fila) {
            $titulo = $this->texto($fila['titulo'] ?? '', $mostrar);

            if ($titulo === null) {
                continue;
            }

            $texto = trim((string) ($fila['texto'] ?? ''));
            $items[] = [
                'numero' => trim((string) ($fila['numero'] ?? '')) !== '' ? (string) $fila['numero'] : (string) ($indice + 1),
                'titulo' => $titulo,
                'texto' => $texto === '' ? null : $this->texto($texto, $mostrar),
            ];
        }

        return $items;
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return list<array{titulo: string, descripcion: ?string}>
     */
    private function fases(array $filas, bool $mostrar): array
    {
        $fases = [];

        foreach ($this->ordenar($filas) as $fila) {
            $titulo = $this->texto($fila['titulo'] ?? '', $mostrar);

            if ($titulo === null) {
                continue;
            }

            $descripcion = trim((string) ($fila['descripcion'] ?? ''));
            $fases[] = [
                'titulo' => $titulo,
                'descripcion' => $descripcion === '' ? null : $this->texto($descripcion, $mostrar),
            ];
        }

        return $fases;
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return list<array{grupo: string, filas: list<array<string, mixed>>}>
     */
    private function normas(array $filas, bool $mostrar): array
    {
        $grupos = [];

        foreach ($this->ordenar($filas) as $fila) {
            $original = trim((string) ($fila['norma'] ?? ''));

            if (! $mostrar && ($original === '' || $original === '[PENDIENTE]' || (str_contains($original, '[PENDIENTE]') && trim((string) ($fila['descripcion'] ?? '')) === ''))) {
                continue;
            }

            $norma = $this->texto($original, $mostrar);
            $descripcion = $this->texto($fila['descripcion'] ?? '', $mostrar);

            if ($norma === null && $descripcion === null) {
                continue;
            }

            $grupo = trim((string) ($fila['grupo'] ?? ''));
            $grupos[$grupo !== '' ? $grupo : 'Normas'][] = [
                'norma' => $norma,
                'descripcion' => $descripcion,
                'enlace' => $this->urlPublica($fila['enlace'] ?? null),
            ];
        }

        $salida = [];

        foreach ($grupos as $grupo => $items) {
            $salida[] = ['grupo' => $grupo, 'filas' => $items];
        }

        return $salida;
    }

    /**
     * @param  list<array<string, mixed>>  $publicaciones
     * @return list<array<string, mixed>>
     */
    private function documentos(array $publicaciones): array
    {
        $items = [];

        foreach ($publicaciones as $publicacion) {
            if (($publicacion['tipo'] ?? '') !== 'Plan Estadístico') {
                continue;
            }

            $acciones = $this->accionesPublicacion($publicacion);
            $items[] = [
                'titulo' => (string) ($publicacion['titulo'] ?? ''),
                'resumen' => trim((string) ($publicacion['resumen'] ?? '')),
                'grupo' => trim((string) ($publicacion['grupo'] ?? '')),
                'url' => $acciones['ver']['url'] ?? $acciones['descarga']['url'] ?? null,
                'externo' => (bool) ($acciones['ver']['externo'] ?? $acciones['descarga']['externo'] ?? false),
            ];
        }

        return $items;
    }

    /**
     * @param  list<array<string, mixed>>  $publicaciones
     * @return array<string, mixed>
     */
    private function paginaDocumentos(array $publicaciones, string $busqueda, int $pagina, int $porPagina, bool $preview): array
    {
        $porPagina = max(1, min(50, $porPagina > 0 ? $porPagina : 4));
        $todos = $this->documentos($publicaciones);
        $consulta = $this->sinAcentos(mb_strtolower(trim($busqueda)));
        $filtrados = $consulta === '' ? $todos : array_values(array_filter($todos, function (array $documento) use ($consulta): bool {
            $texto = $this->sinAcentos(mb_strtolower($documento['titulo'].' '.$documento['resumen'].' '.$documento['grupo']));

            return str_contains($texto, $consulta);
        }));
        $paginas = max(1, (int) ceil(max(1, count($filtrados)) / $porPagina));
        if ($filtrados === []) {
            $paginas = 1;
        }
        $pagina = min(max(1, $pagina), $paginas);
        $texto = trim($busqueda);

        return [
            'items' => array_slice($filtrados, ($pagina - 1) * $porPagina, $porPagina),
            'pagina' => $pagina,
            'paginas' => count($filtrados) === 0 ? 0 : $paginas,
            'por_pagina' => $porPagina,
            'busqueda' => $texto,
            'sin_documentos' => $todos === [],
            'sin_coincidencias' => $todos !== [] && $filtrados === [],
            'preview' => $preview,
            'accion' => route('micrositio.plan-estadistico', array_filter([
                'preview' => $preview ? 1 : null,
            ]), false).'#documentos',
            'enlace' => fn (int $numero): string => route('micrositio.plan-estadistico', array_filter([
                'doc_q' => $texto !== '' ? $texto : null,
                'doc_page' => $numero > 1 ? $numero : null,
                'preview' => $preview ? 1 : null,
            ]), false).'#documentos',
        ];
    }

    private function sinAcentos(string $texto): string
    {
        if (! class_exists(\Normalizer::class)) {
            return strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        }

        $normalizado = \Normalizer::normalize($texto, \Normalizer::FORM_D);

        return preg_replace('/\p{Mn}/u', '', is_string($normalizado) ? $normalizado : $texto) ?? $texto;
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    private function inventario(array $filas, bool $mostrar): array
    {
        $tarjetas = [];

        foreach ($this->ordenar($filas) as $fila) {
            $titulo = $this->texto($fila['titulo'] ?? '', $mostrar);

            if ($titulo === null) {
                continue;
            }

            $conteo = is_numeric($fila['conteo'] ?? null) ? (int) $fila['conteo'] : null;
            $lineas = $this->lineas((string) ($fila['detalle'] ?? ''));
            $registros = $this->registrosInventario($fila['registros'] ?? []);
            $resumen = $this->texto($fila['resumen'] ?? '', false);
            $nota = $this->texto($fila['nota'] ?? '', false);
            $cuellos = $this->cuellos($fila['cuellos'] ?? []);
            $hayDetalle = $lineas !== [] || $registros !== [] || $resumen !== null || $nota !== null || $cuellos !== [];

            $tarjetas[] = [
                'titulo' => $titulo,
                'conteo' => $conteo,
                'es_enlace' => $conteo !== null && $conteo > 0 && $hayDetalle,
                'pendiente' => $conteo === null && $mostrar ? '[PENDIENTE]' : null,
                'detalle' => [
                    'lineas' => $lineas,
                    'registros' => $registros,
                    'resumen' => $resumen,
                    'nota' => $nota,
                    'cuellos' => $cuellos,
                ],
                'fuente' => $this->texto($fila['fuente'] ?? '', false),
            ];
        }

        return $tarjetas;
    }

    /**
     * @return list<array{codigo: string, nombre: string, area: string, tema: string, entidad: string}>
     */
    private function registrosInventario(mixed $filas): array
    {
        if (! is_array($filas)) {
            return [];
        }

        $registros = [];

        foreach ($this->ordenar($filas) as $fila) {
            $nombre = trim((string) ($fila['nombre'] ?? ''));

            if ($nombre === '') {
                continue;
            }

            $registros[] = [
                'codigo' => trim((string) ($fila['codigo'] ?? '')),
                'nombre' => $nombre,
                'area' => trim((string) ($fila['area'] ?? '')),
                'tema' => trim((string) ($fila['tema'] ?? '')),
                'entidad' => trim((string) ($fila['entidad'] ?? '')),
            ];
        }

        return $registros;
    }

    /**
     * @return list<string>
     */
    private function cuellos(mixed $filas): array
    {
        if (! is_array($filas)) {
            return [];
        }

        $textos = [];

        foreach ($this->ordenar($filas) as $fila) {
            $texto = trim((string) ($fila['texto'] ?? ''));

            if ($texto !== '') {
                $textos[] = $texto;
            }
        }

        return $textos;
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return list<array{nombre: string, url: string, logo: ?string}>
     */
    private function enlaces(array $filas): array
    {
        $items = [];

        foreach ($this->ordenar($filas) as $fila) {
            if (array_key_exists('visible', $fila) && ! $fila['visible']) {
                continue;
            }

            $nombre = trim((string) ($fila['nombre'] ?? ''));
            $url = $this->urlPublica($fila['url'] ?? null);

            if ($nombre === '' || $url === null) {
                continue;
            }

            $items[] = [
                'nombre' => $nombre,
                'url' => $url,
                'logo' => $this->imagen(is_string($fila['logo'] ?? null) ? $fila['logo'] : null),
            ];
        }

        return $items;
    }

    /**
     * @return array{ver: ?array<string, mixed>, descarga: ?array<string, mixed>}
     */
    private function acciones(?string $path, mixed $enlace, string $cual, bool $preview): array
    {
        $descarga = $this->urlArchivo($path, $cual, $preview, false);
        $previa = $this->urlArchivo($path, $cual, $preview, true);
        $externo = $this->urlPublica($enlace);

        if ($descarga !== null) {
            return [
                'ver' => ['url' => $previa ?? $descarga, 'previa' => $previa !== null, 'externo' => false],
                'descarga' => ['url' => $descarga, 'externo' => false],
            ];
        }

        if ($externo !== null) {
            return [
                'ver' => ['url' => $externo, 'previa' => false, 'externo' => true],
                'descarga' => ['url' => $externo, 'externo' => true],
            ];
        }

        return ['ver' => null, 'descarga' => null];
    }

    /**
     * @param  array<string, mixed>  $publicacion
     * @return array{ver: ?array<string, mixed>, descarga: ?array<string, mixed>}
     */
    private function accionesPublicacion(array $publicacion): array
    {
        $archivo = is_string($publicacion['archivo_url'] ?? null) ? $publicacion['archivo_url'] : null;
        $previa = is_string($publicacion['vista_previa_url'] ?? null) ? $publicacion['vista_previa_url'] : null;
        $enlace = $this->urlPublica($publicacion['enlace'] ?? null);

        if ($archivo !== null) {
            return [
                'ver' => ['url' => $previa ?? $archivo, 'previa' => $previa !== null, 'externo' => false],
                'descarga' => ['url' => $archivo, 'externo' => false],
            ];
        }

        if ($enlace !== null) {
            return [
                'ver' => ['url' => $enlace, 'previa' => false, 'externo' => true],
                'descarga' => ['url' => $enlace, 'externo' => true],
            ];
        }

        return ['ver' => null, 'descarga' => null];
    }

    /**
     * @param  list<array<string, mixed>>  $publicaciones
     */
    private function hayPreviaPublicaciones(array $publicaciones): bool
    {
        foreach ($publicaciones as $publicacion) {
            if (($publicacion['tipo'] ?? '') === 'Plan Estadístico' && is_string($publicacion['vista_previa_url'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    private function embed(?string $url): ?string
    {
        $url = $this->urlPublica($url);

        if ($url === null) {
            return null;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?? $host;
        $path = (string) parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $consulta);

        if (in_array($host, ['youtube.com', 'm.youtube.com', 'youtube-nocookie.com'], true)) {
            $id = $consulta['v'] ?? null;

            if (! is_string($id) && preg_match('#/(?:embed|shorts)/([A-Za-z0-9_-]{11})#', $path, $coincidencia) === 1) {
                $id = $coincidencia[1];
            }

            if (is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) === 1) {
                return 'https://www.youtube-nocookie.com/embed/'.$id;
            }
        }

        if ($host === 'youtu.be' && preg_match('#^/([A-Za-z0-9_-]{11})#', $path, $coincidencia) === 1) {
            return 'https://www.youtube-nocookie.com/embed/'.$coincidencia[1];
        }

        if (in_array($host, ['vimeo.com', 'player.vimeo.com'], true) && preg_match('#/(?:video/)?(\d+)#', $path, $coincidencia) === 1) {
            return 'https://player.vimeo.com/video/'.$coincidencia[1].'?dnt=1';
        }

        return null;
    }

    /**
     * @return array{url: string, texto: string}|null
     */
    private function enlaceConTexto(mixed $url, mixed $texto): ?array
    {
        $destino = $this->urlPublica($url);

        if ($destino === null) {
            return null;
        }

        $etiqueta = trim((string) $texto);

        return ['url' => $destino, 'texto' => $etiqueta !== '' ? $etiqueta : $destino];
    }

    private function urlArchivo(?string $path, string $cual, bool $preview, bool $inline): ?string
    {
        if ($inline && is_string($path) && strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'pdf') {
            return null;
        }

        if ($this->rutaLocal($path)) {
            return route('micrositio.plan-estadistico.archivo', array_filter([
                'cual' => $cual,
                'preview' => $preview ? 1 : null,
                'inline' => $inline ? 1 : null,
            ]));
        }

        if (is_string($path) && str_starts_with($path, 'micrositio/') && ! str_contains($path, '..') && Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->url($path);
        }

        return null;
    }

    private function rutaLocal(?string $path): bool
    {
        return is_string($path)
            && str_starts_with($path, 'micrositio/plan-estadistico/')
            && ! str_contains($path, '..')
            && ! str_contains($path, '\\')
            && Storage::disk('local')->exists($path);
    }

    private function imagen(?string $path): ?string
    {
        return $this->medioPublico($path);
    }

    private function medioPublico(?string $path): ?string
    {
        if ($path === null || $path === '' || str_contains($path, '..') || str_contains($path, '\\')) {
            return null;
        }

        if (str_starts_with($path, 'img/') && is_file(public_path($path))) {
            return asset($path);
        }

        if (str_starts_with($path, 'micrositio/') && Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->url($path);
        }

        return null;
    }

    private function urlPublica(mixed $url): ?string
    {
        if (! is_string($url)) {
            return null;
        }

        $url = trim($url);

        if ($url === '') {
            return null;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_contains($url, '\\')) {
            return $url;
        }

        $partes = parse_url($url);
        $esquema = strtolower((string) (is_array($partes) ? ($partes['scheme'] ?? '') : ''));

        if (! in_array($esquema, ['http', 'https'], true) || ! is_array($partes) || ! isset($partes['host'])) {
            return null;
        }

        return $url;
    }

    private function texto(mixed $valor, bool $mostrarPendientes): ?string
    {
        $texto = trim((string) $valor);

        if ($texto === '' || $texto === '[PENDIENTE]') {
            return $mostrarPendientes ? '[PENDIENTE]' : null;
        }

        if ($mostrarPendientes || ! str_contains($texto, '[PENDIENTE]')) {
            return $texto;
        }

        $limpio = trim(str_replace('[PENDIENTE]', '', $texto));
        $limpio = trim($limpio, " \t\n\r\0\x0B—-–:");

        return $limpio === '' ? null : $limpio;
    }

    private function fecha(?string $fecha, bool $mostrar): ?string
    {
        $fecha = trim((string) $fecha);

        if ($fecha === '') {
            return $mostrar ? '[PENDIENTE]' : null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $partes) === 1) {
            return $partes[3].'/'.$partes[2].'/'.$partes[1];
        }

        return $this->texto($fecha, $mostrar);
    }

    private function tituloConEnfasis(string $titulo, ?string $enfasis): string
    {
        $seguro = e($titulo);

        if ($enfasis === null || $enfasis === '[PENDIENTE]' || ! str_contains($titulo, $enfasis)) {
            return $seguro;
        }

        return str_replace(e($enfasis), '<em>'.e($enfasis).'</em>', $seguro);
    }

    private function rotulo(?string $etiqueta, ?string $aprobacion): ?string
    {
        $partes = array_values(array_filter([$etiqueta, $aprobacion], fn (?string $parte): bool => $parte !== null && $parte !== '[PENDIENTE]'));

        return $partes === [] ? null : implode(' · ', $partes);
    }

    /**
     * @param  list<mixed>  $filas
     * @return list<array<string, mixed>>
     */
    private function ordenar(array $filas): array
    {
        $validas = [];
        $indice = 0;

        foreach ($filas as $fila) {
            if (! is_array($fila)) {
                continue;
            }

            $fila['_indice'] = $indice++;
            $validas[] = $fila;
        }

        usort($validas, function (array $a, array $b): int {
            $orden = ((int) ($a['orden'] ?? 0)) <=> ((int) ($b['orden'] ?? 0));

            return $orden !== 0 ? $orden : ($a['_indice'] <=> $b['_indice']);
        });

        return array_map(function (array $fila): array {
            unset($fila['_indice']);

            return $fila;
        }, $validas);
    }

    /**
     * @return list<string>
     */
    private function lineas(string $texto): array
    {
        $partes = preg_split('/\R/', $texto) ?: [];

        return array_values(array_filter(array_map(trim(...), $partes), fn (string $linea): bool => $linea !== ''));
    }
}
