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
    public function presentar(bool $preview, array $publicaciones): array
    {
        $atributos = $this->atributos($preview);
        $mostrar = (bool) ($atributos['mostrar_pendientes'] ?? true);
        $accesos = $this->accesos(is_array($atributos['accesos'] ?? null) ? $atributos['accesos'] : [], $mostrar);
        $porClave = [];

        foreach ($accesos as $acceso) {
            $porClave[$acceso['clave']] = $acceso;
        }

        $bloques = [];

        foreach (['diagnostico', 'marco-juridico', 'documentos', 'inventario', 'glosario'] as $clave) {
            $bloques[$clave] = [
                'titulo' => $porClave[$clave]['etiqueta'] ?? null,
                'ancla' => $porClave[$clave]['ancla'] ?? $clave,
            ];
        }

        $documento = $this->acciones(
            is_string($atributos['documento_archivo_path'] ?? null) ? $atributos['documento_archivo_path'] : null,
            $atributos['documento_enlace'] ?? null,
            'documento',
            $preview,
        );
        $diagnostico = $this->acciones(
            is_string($atributos['diagnostico_archivo_path'] ?? null) ? $atributos['diagnostico_archivo_path'] : null,
            $atributos['diagnostico_enlace'] ?? null,
            'diagnostico',
            $preview,
        );
        $grupos = $this->documentos($publicaciones);
        $titulo = $this->texto($atributos['hero_titulo'] ?? '', $mostrar);

        return [
            'titulo_pagina' => $titulo ?? 'Plan Estadístico',
            'mostrar_pendientes' => $mostrar,
            'mensaje_documentos' => 'Todavía no hay documentos publicados en este plan.',
            'hero' => [
                'titulo' => $titulo,
                'definicion' => $this->texto($atributos['hero_definicion'] ?? '', $mostrar),
                'boton' => $this->texto($atributos['hero_boton'] ?? '', $mostrar),
                'ancla' => $this->ancla((string) ($atributos['hero_boton_ancla'] ?? ''), 'documento-destacado'),
                'imagen' => $this->imagen(is_string($atributos['hero_imagen_path'] ?? null) ? $atributos['hero_imagen_path'] : null),
                'alt' => $this->texto($atributos['hero_imagen_alt'] ?? '', false) ?? ($titulo ?? 'Plan Estadístico Departamental del Meta'),
                'credito' => $this->texto($atributos['hero_credito'] ?? '', false),
            ],
            'documento' => [
                'etiqueta' => $this->texto($atributos['documento_etiqueta'] ?? '', $mostrar),
                'titulo' => $this->texto($atributos['documento_titulo'] ?? '', $mostrar),
                'aprobacion' => $this->texto($atributos['documento_aprobacion'] ?? '', $mostrar),
                'fecha' => $this->fecha(is_string($atributos['documento_fecha'] ?? null) ? $atributos['documento_fecha'] : null, $mostrar),
                'archivo' => $documento['ver'] === null && $documento['descarga'] === null
                    ? ($mostrar ? '[PENDIENTE]' : null)
                    : null,
                'acciones' => $documento,
            ],
            'accesos' => $accesos,
            'bloques' => $bloques,
            'fases' => [
                'titulo' => $this->texto($atributos['fases_titulo'] ?? '', $mostrar),
                'items' => $this->fases(is_array($atributos['fases'] ?? null) ? $atributos['fases'] : [], $mostrar),
            ],
            'diagnostico' => [
                'texto' => $this->texto($atributos['diagnostico_texto'] ?? '', $mostrar),
                'archivo' => $diagnostico['ver'] === null && $diagnostico['descarga'] === null
                    ? ($mostrar ? '[PENDIENTE]' : null)
                    : null,
                'acciones' => $diagnostico,
            ],
            'normas' => $this->normas(is_array($atributos['normas'] ?? null) ? $atributos['normas'] : [], $mostrar),
            'grupos_documentos' => $grupos,
            'inventario' => $this->inventario(is_array($atributos['inventario'] ?? null) ? $atributos['inventario'] : [], $mostrar),
            'sicode' => $this->enlaceConTexto($atributos['sicode_url'] ?? null, $atributos['sicode_texto'] ?? null, $mostrar),
            'gobernanza' => [
                'titulo' => $this->texto($atributos['gobernanza_titulo'] ?? '', $mostrar),
                'acto' => $this->texto($atributos['gobernanza_acto'] ?? '', $mostrar),
                'miembros' => $this->texto($atributos['gobernanza_miembros'] ?? '', $mostrar),
            ],
            'icet' => $this->icet($atributos, $mostrar),
            'glosario' => $this->glosario(is_array($atributos['glosario'] ?? null) ? $atributos['glosario'] : [], $mostrar),
            'hay_visor' => ($documento['ver']['previa'] ?? false) || ($diagnostico['ver']['previa'] ?? false) || $this->hayPrevia($grupos),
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

        if (! $this->rutaLocal(is_string($path) ? $path : null)) {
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
     * @param  list<array<string, mixed>>  $filas
     * @return list<array{clave: string, etiqueta: string, icono: string, ancla: string}>
     */
    private function accesos(array $filas, bool $mostrar): array
    {
        $accesos = [];

        foreach ($this->ordenar($filas) as $fila) {
            $etiqueta = $this->texto($fila['etiqueta'] ?? '', $mostrar);

            if ($etiqueta === null) {
                continue;
            }

            $clave = (string) ($fila['clave'] ?? '');
            $accesos[] = [
                'clave' => $clave,
                'etiqueta' => $etiqueta,
                'icono' => (string) ($fila['icono'] ?? ''),
                'ancla' => $this->ancla((string) ($fila['ancla'] ?? ''), $clave !== '' ? $clave : 'seccion'),
            ];
        }

        return $accesos;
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
            $descripcion = $this->texto($fila['descripcion'] ?? '', $mostrar);

            if ($titulo === null && $descripcion === null) {
                continue;
            }

            $fases[] = [
                'titulo' => $titulo ?? '',
                'descripcion' => $descripcion,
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

            if (! $mostrar && ($original === '' || str_contains($original, '[PENDIENTE]'))) {
                continue;
            }

            $norma = $this->texto($original, $mostrar);
            $anio = $this->texto($fila['anio'] ?? '', $mostrar);
            $descripcion = $this->texto($fila['descripcion'] ?? '', $mostrar);

            if ($norma === null && $anio === null && $descripcion === null) {
                continue;
            }

            $grupo = trim((string) ($fila['grupo'] ?? ''));

            if ($grupo === '') {
                $grupo = 'Normas';
            }

            $grupos[$grupo][] = [
                'norma' => $norma,
                'anio' => $anio,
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
     * @return list<array{nombre: ?string, documentos: list<array<string, mixed>>}>
     */
    private function documentos(array $publicaciones): array
    {
        $grupos = [];

        foreach ($publicaciones as $publicacion) {
            if (($publicacion['tipo'] ?? '') !== 'Plan Estadístico') {
                continue;
            }

            $nombre = trim((string) ($publicacion['grupo'] ?? ''));
            $fecha = (string) ($publicacion['fecha'] ?? '');
            $grupos[$nombre][] = [
                'titulo' => (string) ($publicacion['titulo'] ?? ''),
                'resumen' => trim((string) ($publicacion['resumen'] ?? '')),
                'anio' => preg_match('/^\d{4}/', $fecha) === 1 ? substr($fecha, 0, 4) : '',
                'acciones' => $this->accionesPublicacion($publicacion),
            ];
        }

        $salida = [];

        foreach ($grupos as $nombre => $documentos) {
            $salida[] = [
                'nombre' => $nombre !== '' ? $nombre : null,
                'documentos' => $documentos,
            ];
        }

        return $salida;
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

            $conteo = $fila['conteo'] ?? null;
            $conteo = is_numeric($conteo) ? (int) $conteo : null;
            $detalle = $this->lineas((string) ($fila['detalle'] ?? ''));

            if ($conteo !== null && $conteo > 0 && $detalle === [] && $mostrar) {
                $detalle = ['[PENDIENTE]'];
            }

            $tarjetas[] = [
                'titulo' => $titulo,
                'conteo' => $conteo,
                'es_enlace' => $conteo !== null && $conteo > 0,
                'pendiente' => $conteo === null && $mostrar ? '[PENDIENTE]' : null,
                'detalle' => $detalle,
            ];
        }

        return $tarjetas;
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return list<array{termino: ?string, definicion: ?string}>
     */
    private function glosario(array $filas, bool $mostrar): array
    {
        $terminos = [];

        foreach ($this->ordenar($filas) as $fila) {
            $termino = $this->texto($fila['termino'] ?? '', $mostrar);
            $definicion = $this->texto($fila['definicion'] ?? '', $mostrar);

            if ($termino === null && $definicion === null) {
                continue;
            }

            $terminos[] = [
                'termino' => $termino,
                'definicion' => $definicion,
            ];
        }

        return $terminos;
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

        foreach (is_array($atributos['icet_figuras'] ?? null) ? $atributos['icet_figuras'] : [] as $figura) {
            if (! is_array($figura)) {
                continue;
            }

            $indicador = $this->texto($figura['indicador'] ?? '', $mostrar);

            if ($indicador === null) {
                continue;
            }

            $figuras[] = [
                'indicador' => $indicador,
                'base' => is_numeric($figura['valor_base'] ?? null) ? (int) $figura['valor_base'] : null,
                'comparado' => is_numeric($figura['valor_comparado'] ?? null) ? (int) $figura['valor_comparado'] : null,
            ];
        }

        return [
            'titulo' => $this->texto($atributos['icet_titulo'] ?? '', $mostrar),
            'texto' => $this->texto($atributos['icet_texto'] ?? '', $mostrar),
            'fuente' => $this->texto($atributos['icet_fuente'] ?? '', $mostrar),
            'anio_base' => $atributos['icet_anio_base'] ?? null,
            'anio_comparado' => $atributos['icet_anio_comparado'] ?? null,
            'figuras' => $figuras,
            'visor' => $this->enlaceConTexto($atributos['icet_enlace'] ?? null, $atributos['icet_enlace_texto'] ?? null, $mostrar),
            'boletin' => $this->enlaceConTexto($atributos['icet_boletin_url'] ?? null, $atributos['icet_boletin_texto'] ?? null, $mostrar),
        ];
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
     * @return array{url: string, texto: string, externo: bool}|null
     */
    private function enlaceConTexto(mixed $url, mixed $texto, bool $mostrar): ?array
    {
        $destino = $this->urlPublica($url);

        if ($destino === null) {
            return null;
        }

        $etiqueta = $this->texto($texto, $mostrar) ?? $destino;
        $externo = ! str_starts_with($destino, '/');

        return ['url' => $destino, 'texto' => $etiqueta, 'externo' => $externo];
    }

    private function urlArchivo(?string $path, string $cual, bool $preview, bool $inline): ?string
    {
        if (! $this->rutaLocal($path)) {
            return null;
        }

        if ($inline && strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'pdf') {
            return null;
        }

        return route('micrositio.plan-estadistico.archivo', array_filter([
            'cual' => $cual,
            'preview' => $preview ? 1 : null,
            'inline' => $inline ? 1 : null,
        ]));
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

    private function ancla(string $valor, string $defecto): string
    {
        $ancla = preg_replace('/[^a-z0-9\-]/', '', strtolower(trim($valor))) ?? '';

        return $ancla !== '' ? $ancla : $defecto;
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

    /**
     * @param  list<array{nombre: ?string, documentos: list<array<string, mixed>>}>  $grupos
     */
    private function hayPrevia(array $grupos): bool
    {
        foreach ($grupos as $grupo) {
            foreach ($grupo['documentos'] as $documento) {
                if ($documento['acciones']['ver']['previa'] ?? false) {
                    return true;
                }
            }
        }

        return false;
    }
}
