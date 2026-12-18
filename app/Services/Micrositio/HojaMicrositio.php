<?php

namespace App\Services\Micrositio;

use App\Models\Dashboard;
use App\Models\MicrositioPolitica;
use App\Models\MicrositioTema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Throwable;

class HojaMicrositio
{
    public function __construct(private readonly PublicadorMicrositio $publicador) {}

    public function exportar(string $seccion, string $ruta): void
    {
        $definicion = $this->definicion($seccion);
        $filas = [];

        $registros = $seccion === 'politicas'
            ? MicrositioPolitica::query()->orderBy('orden')->orderBy('id')->get()->map(fn (MicrositioPolitica $politica): array => [
                'id' => $politica->id,
                'atributos' => array_merge($politica->only($politica->getFillable()), ['tesseracore_id' => $politica->idTesseracore()], $politica->inventario_documentos ?? []),
            ])->all()
            : $this->publicador->registrosBorrador($seccion);

        foreach ($registros as $registro) {
            $linea = [(string) $registro['id']];

            foreach (array_keys($definicion['columnas']) as $columna) {
                $linea[] = $this->celda($registro['atributos'][$columna] ?? null);
            }

            $filas[] = $linea;
        }

        $this->escribir($ruta, array_merge(['id'], array_values($definicion['columnas'])), $filas, $definicion['instrucciones']);
    }

    public function plantilla(string $seccion, string $ruta): void
    {
        $definicion = $this->definicion($seccion);
        $ejemplo = array_merge([''], $definicion['ejemplo']);

        $this->escribir(
            $ruta,
            array_merge(['id'], array_values($definicion['columnas'])),
            [$ejemplo],
            $definicion['instrucciones'],
        );
    }

    public function importar(string $seccion, string $ruta): int
    {
        $definicion = $this->definicion($seccion);
        $reader = new Reader;
        try {
            $reader->open($ruta);
        } catch (Throwable $exception) {
            if ($seccion === 'politicas') {
                throw ValidationException::withMessages(['archivo' => 'No se pudo leer el archivo. Use la plantilla Excel (.xlsx) de políticas públicas.']);
            }
            throw $exception;
        }
        $identificadores = [];
        $identificadoresApi = [];
        $encabezados = null;
        $filas = [];
        $errores = [];
        $numero = 1;

        try {
            foreach ($reader->getSheetIterator() as $hoja) {
                foreach ($hoja->getRowIterator() as $row) {
                    $valores = array_map(fn (mixed $valor): string => trim((string) $valor), $row->toArray());

                    if ($encabezados === null) {
                        $encabezados = $valores;
                        if ($seccion === 'politicas' && array_diff(['nombre'], array_map($this->normalizar(...), $encabezados)) !== []) {
                            throw ValidationException::withMessages(['archivo' => 'La hoja debe incluir la columna nombre. Use la plantilla de políticas públicas.']);
                        }

                        continue;
                    }

                    $numero++;

                    if (count(array_filter($valores, fn (string $valor): bool => $valor !== '')) === 0) {
                        continue;
                    }

                    $registro = [];

                    foreach ($encabezados as $indice => $encabezado) {
                        $registro[$this->normalizar($encabezado)] = $valores[$indice] ?? '';
                    }

                    if (($registro[$definicion['marca_ejemplo']] ?? '') === 'EJEMPLO') {
                        continue;
                    }

                    if ($seccion === 'politicas' && count($filas) + count($errores) >= 1000) {
                        throw ValidationException::withMessages(['archivo' => 'El archivo admite hasta 1000 políticas por importación.']);
                    }
                    try {
                        $fila = $definicion['interpretar']($registro);
                        if ($seccion === 'politicas') {
                            if (isset($identificadores[$fila['slug']])) {
                                throw ValidationException::withMessages(['slug' => 'El identificador '.$fila['slug'].' está repetido en el archivo.']);
                            }
                            $identificadores[$fila['slug']] = true;
                            $idApi = $fila['tesseracore']['policy_id'] ?? null;
                            if ($idApi !== null && isset($identificadoresApi[$idApi])) {
                                throw ValidationException::withMessages(['tesseracore_id' => 'El ID de API '.$idApi.' está repetido en el archivo.']);
                            }
                            if ($idApi !== null) {
                                $identificadoresApi[$idApi] = true;
                            }
                        }
                        $filas[] = $fila;
                    } catch (ValidationException $exception) {
                        $errores[] = 'Fila '.$numero.': '.collect($exception->errors())->flatten()->first();
                    }
                }

                break;
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            if ($seccion === 'politicas') {
                throw ValidationException::withMessages(['archivo' => 'No se pudo leer el archivo. Use la plantilla Excel (.xlsx) de políticas públicas.']);
            }
            throw $exception;
        } finally {
            $reader->close();
        }

        if ($errores !== []) {
            throw ValidationException::withMessages(['archivo' => $errores]);
        }

        $modelo = $this->publicador->modelo($seccion);

        if ($seccion === 'indicadores') {
            $visibilidad = $modelo::query()->pluck('es_publico', 'codigo');
            $filas = array_map(function (array $fila) use ($visibilidad): array {
                $fila['es_publico'] = (bool) ($visibilidad[$fila['codigo']] ?? false);

                return $fila;
            }, $filas);
        }

        if ($seccion === 'politicas') {
            DB::transaction(function () use ($filas, $modelo): void {
                foreach ($filas as $fila) {
                    $modelo::query()->updateOrCreate(['slug' => $fila['slug']], $fila);
                }
            });

            return count($filas);
        }

        DB::transaction(function () use ($filas, $modelo): void {
            $modelo::query()->delete();

            foreach ($filas as $fila) {
                $modelo::query()->create($fila);
            }
        });

        return count($filas);
    }

    /**
     * @param  list<string>  $encabezados
     * @param  list<list<mixed>>  $filas
     * @param  list<string>  $instrucciones
     */
    private function escribir(string $ruta, array $encabezados, array $filas, array $instrucciones): void
    {
        $writer = new Writer;
        $writer->openToFile($ruta);
        $writer->getCurrentSheet()->setName('Datos');
        $writer->addRow(Row::fromValues($encabezados));

        foreach ($filas as $fila) {
            $writer->addRow(Row::fromValues(array_values($fila)));
        }

        if ($instrucciones !== []) {
            $writer->addNewSheetAndMakeItCurrent()->setName('Instrucciones');

            foreach ($instrucciones as $linea) {
                $writer->addRow(Row::fromValues([$linea]));
            }
        }

        $writer->close();
    }

    /**
     * @return array{columnas: array<string, string>, ejemplo: list<mixed>, instrucciones: list<string>, marca_ejemplo: string, interpretar: callable}
     */
    private function definicion(string $seccion): array
    {
        $instrucciones = [
            'La primera fila es el encabezado. No la modifique.',
            'La fila de ejemplo trae EJEMPLO en la columna marcada y se ignora al importar.',
            'La importación reemplaza todo el borrador de la sección. El id del archivo se ignora.',
            'Los cambios quedan en borrador hasta que publique la sección en el CMS.',
            'No invente cifras. Si un dato es ilustrativo, marque es_ejemplo en 1.',
        ];

        return match ($seccion) {
            'politicas' => [
                'columnas' => [
                    'slug' => 'slug', 'nombre' => 'nombre', 'descripcion' => 'descripcion',
                    'objetivo' => 'objetivo', 'ordenanza' => 'ordenanza', 'vigencia' => 'vigencia',
                    'responsable' => 'responsable', 'orden' => 'orden', 'es_ejemplo' => 'es_ejemplo',
                    'estado_ciclo' => 'estado_ciclo', 'enlace_responsable' => 'enlace_responsable',
                    ...array_combine(MicrositioPolitica::INVENTARIO, MicrositioPolitica::INVENTARIO),
                    'tesseracore_id' => 'tesseracore_id',
                ],
                'ejemplo' => ['politica-ejemplo', 'EJEMPLO', 'Descripción de la política', 'Objetivo de la política', 'Ordenanza 000 de 2026', '2026 - 2036', 'Dependencia líder', 0, 0, 'adoptada', '', '', '', '', '', '', '', ''],
                'instrucciones' => [
                    'Complete una fila por política. La hoja Datos contiene los registros; no cambie los encabezados.',
                    'La fila con nombre EJEMPLO se ignora. Reemplácela o agregue sus políticas debajo.',
                    'Nombre es obligatorio; descripción puede quedar pendiente. Si deja slug vacío, se genera a partir del nombre.',
                    'Slug es el identificador único: letras minúsculas, números y guiones. No lo cambie al actualizar una política.',
                    'Un slug existente actualiza la política; uno nuevo la crea. No se eliminan las políticas ausentes del archivo.',
                    'Para actualizar políticas existentes, use Exportar y conserve sus slugs. El id es informativo y no se importa.',
                    'Los documentos existentes se conservan. Adjunte los PDF y otros archivos desde Editar en el panel.',
                    'Los campos opcionales vacíos se limpian. Las columnas opcionales ausentes conservan el dato existente.',
                    'estado_ciclo: adoptada, expirada o en_formulacion. responsable es la dependencia líder; enlace_responsable es la persona del checklist (solo uso administrativo).',
                    'Inventario documental: X o 1 indica disponibilidad en el checklist; 0 indica ausencia confirmada; vacío significa sin información. No adjunta archivos.',
                    'Vigencia puede escribirse como 2026 - 2036. Orden debe ser un entero mayor o igual a cero.',
                    'es_ejemplo: 0 para una política real; 1 para una prueba visible solo en vista previa.',
                    'Se admiten hasta 1000 políticas por archivo. Si hay errores, no se aplica ninguna fila.',
                    'tesseracore_id: ID numérico de la política en la API. Conserva el vínculo al exportar e importar; vacío lo elimina. No incluya los datos JSON de seguimiento.',
                    'La importación guarda borradores. Revise Vista previa y pulse Publicar para mostrarlos en el micrositio.',
                ],
                'marca_ejemplo' => 'nombre',
                'interpretar' => $this->interpretarPolitica(...),
            ],
            'cifras' => [
                'columnas' => [
                    'valor' => 'valor',
                    'descripcion' => 'descripcion',
                    'fuente' => 'fuente',
                    'fecha_corte' => 'fecha_corte',
                    'es_ejemplo' => 'es_ejemplo',
                    'orden' => 'orden',
                ],
                'ejemplo' => ['EJEMPLO', 'Descripción de ejemplo', 'Fuente de ejemplo', '2026-01-01', 1, 0],
                'instrucciones' => $instrucciones,
                'marca_ejemplo' => 'valor',
                'interpretar' => fn (array $fila): array => [
                    'valor' => $this->requerido($fila, 'valor'),
                    'descripcion' => $this->requerido($fila, 'descripcion'),
                    'fuente' => $this->requerido($fila, 'fuente'),
                    'fecha_corte' => $this->fecha($this->requerido($fila, 'fecha_corte')),
                    'es_ejemplo' => $this->booleano($fila['es_ejemplo'] ?? '0'),
                    'orden' => (int) ($fila['orden'] ?? 0),
                ],
            ],
            'temas' => [
                'columnas' => ['slug' => 'slug', 'nombre' => 'nombre', 'orden' => 'orden'],
                'ejemplo' => ['ejemplo', 'EJEMPLO', 0],
                'instrucciones' => $instrucciones,
                'marca_ejemplo' => 'nombre',
                'interpretar' => fn (array $fila): array => [
                    'slug' => $this->requerido($fila, 'slug'),
                    'nombre' => $this->requerido($fila, 'nombre'),
                    'orden' => (int) ($fila['orden'] ?? 0),
                ],
            ],
            'indicadores' => [
                'columnas' => [
                    'codigo' => 'codigo',
                    'nombre' => 'nombre',
                    'tema_slug' => 'tema_slug',
                    'dashboard_uuid' => 'dashboard_uuid',
                    'descripcion' => 'descripcion',
                    'es_ejemplo' => 'es_ejemplo',
                    'conjunto_datos' => 'conjunto_datos',
                    'orden' => 'orden',
                ],
                'ejemplo' => ['EJEMPLO', 'Nombre de ejemplo', 'finanzas', '00000000-0000-0000-0000-000000000000', 'Descripción de ejemplo', 1, '', 0],
                'instrucciones' => array_merge($instrucciones, [
                    'tema_slug corresponde al código de un eje temático existente.',
                    'dashboard_uuid es obligatorio y debe coincidir con un tablero ya sincronizado con Superset.',
                    'La carga no modifica la visibilidad pública. Esa decisión se toma en Micrositio GIEE > Indicadores.',
                    'conjunto_datos admite vacío o pasiva.',
                ]),
                'marca_ejemplo' => 'codigo',
                'interpretar' => function (array $fila): array {
                    $slug = $this->requerido($fila, 'tema_slug');
                    $tema = MicrositioTema::query()->where('slug', $slug)->first();

                    if ($tema === null) {
                        throw ValidationException::withMessages(['tema_slug' => 'No existe el tema '.$slug.'.']);
                    }

                    $uuid = $this->requerido($fila, 'dashboard_uuid');

                    if (! preg_match('/^[0-9a-fA-F-]{36}$/', $uuid)) {
                        throw ValidationException::withMessages(['dashboard_uuid' => 'El UUID del tablero no tiene formato válido.']);
                    }

                    $dashboard = Dashboard::query()->where('superset_embedded_uuid', $uuid)->first();

                    if ($dashboard === null) {
                        throw ValidationException::withMessages(['dashboard_uuid' => 'No existe un tablero sincronizado con el UUID '.$uuid.'.']);
                    }

                    $conjunto = trim((string) ($fila['conjunto_datos'] ?? ''));

                    if ($conjunto !== '' && $conjunto !== 'pasiva') {
                        throw ValidationException::withMessages(['conjunto_datos' => 'El conjunto de datos solo puede ser pasiva o vacío.']);
                    }

                    return [
                        'codigo' => $this->requerido($fila, 'codigo'),
                        'nombre' => $this->requerido($fila, 'nombre'),
                        'micrositio_tema_id' => $tema->id,
                        'dashboard_id' => $dashboard->id,
                        'dashboard_uuid' => $uuid,
                        'descripcion' => $this->requerido($fila, 'descripcion'),
                        'es_ejemplo' => $this->booleano($fila['es_ejemplo'] ?? '0'),
                        'conjunto_datos' => $conjunto !== '' ? $conjunto : null,
                        'orden' => (int) ($fila['orden'] ?? 0),
                    ];
                },
            ],
            'publicaciones' => [
                'columnas' => [
                    'tipo' => 'tipo',
                    'titulo' => 'titulo',
                    'fecha' => 'fecha',
                    'resumen' => 'resumen',
                    'grupo' => 'grupo',
                    'enlace' => 'enlace',
                    'es_ejemplo' => 'es_ejemplo',
                    'orden' => 'orden',
                ],
                'ejemplo' => ['EJEMPLO', 'Título de ejemplo', '2026-01-01', 'Resumen de ejemplo', '', '', 1, 0],
                'instrucciones' => array_merge($instrucciones, ['El archivo se carga en el formulario del CMS, no en el Excel.']),
                'marca_ejemplo' => 'tipo',
                'interpretar' => fn (array $fila): array => [
                    'tipo' => $this->requerido($fila, 'tipo'),
                    'titulo' => $this->requerido($fila, 'titulo'),
                    'fecha' => $this->fecha($this->requerido($fila, 'fecha')),
                    'resumen' => $this->requerido($fila, 'resumen'),
                    'grupo' => trim((string) ($fila['grupo'] ?? '')) ?: null,
                    'enlace' => trim((string) ($fila['enlace'] ?? '')) ?: null,
                    'es_ejemplo' => $this->booleano($fila['es_ejemplo'] ?? '0'),
                    'orden' => (int) ($fila['orden'] ?? 0),
                ],
            ],
            'menu' => [
                'columnas' => ['texto' => 'texto', 'url' => 'url', 'orden' => 'orden'],
                'ejemplo' => ['EJEMPLO', '/micrositio', 0],
                'instrucciones' => $instrucciones,
                'marca_ejemplo' => 'texto',
                'interpretar' => fn (array $fila): array => [
                    'texto' => $this->requerido($fila, 'texto'),
                    'url' => $this->requerido($fila, 'url'),
                    'orden' => (int) ($fila['orden'] ?? 0),
                ],
            ],
            default => throw ValidationException::withMessages(['seccion' => 'Esta sección no tiene plantilla de Excel.']),
        };
    }

    /** @param array<string, string> $fila */
    private function interpretarPolitica(array $fila): array
    {
        $datos = array_intersect_key($fila, array_flip(['slug', 'nombre', 'descripcion', 'objetivo', 'ordenanza', 'vigencia', 'responsable', 'orden', 'es_ejemplo', 'estado_ciclo', 'enlace_responsable']));
        $datos['slug'] = filled($datos['slug'] ?? null) ? $datos['slug'] : Str::slug($datos['nombre'] ?? '');
        if (array_key_exists('es_ejemplo', $datos)) {
            $datos['es_ejemplo'] = match (mb_strtolower($datos['es_ejemplo'])) {
                '', '0', 'no', 'false' => false,
                '1', 'si', 'sí', 'true' => true,
                default => $datos['es_ejemplo'],
            };
        }
        if (array_key_exists('orden', $datos) && $datos['orden'] === '') {
            $datos['orden'] = 0;
        }
        foreach (['objetivo', 'ordenanza', 'vigencia', 'responsable', 'enlace_responsable'] as $campo) {
            if (array_key_exists($campo, $datos) && $datos[$campo] === '') {
                $datos[$campo] = null;
            }
        }

        $inventario = [];
        foreach (MicrositioPolitica::INVENTARIO as $campo) {
            if (array_key_exists($campo, $fila)) {
                $inventario[$campo] = match (mb_strtolower($fila[$campo])) {
                    '' => null,
                    'x', '1', 'si', 'sí', 'true' => true,
                    '0', 'no', 'false' => false,
                    default => throw ValidationException::withMessages([$campo => 'Use X, 1, 0 o vacío en '.$campo.'.']),
                };
            }
        }

        $validados = Validator::make($datos, [
            'slug' => ['required', 'string', 'max:200', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'nombre' => ['required', 'string', 'max:200'],
            'descripcion' => ['sometimes', 'string', 'max:5000'],
            'estado_ciclo' => ['sometimes', 'required', 'in:'.implode(',', array_keys(MicrositioPolitica::ESTADOS_CICLO))],
            'enlace_responsable' => ['sometimes', 'nullable', 'string', 'max:150'],
            'objetivo' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'ordenanza' => ['sometimes', 'nullable', 'string', 'max:255'],
            'vigencia' => ['sometimes', 'nullable', 'string', 'max:255'],
            'responsable' => ['sometimes', 'nullable', 'string', 'max:255'],
            'orden' => ['sometimes', 'integer', 'min:0'],
            'es_ejemplo' => ['sometimes', 'boolean'],
        ], [
            'slug.regex' => 'El identificador debe usar letras minúsculas, números y guiones.',
            'slug.required' => 'Escriba un identificador o un nombre válido.',
            'nombre.required' => 'El nombre es obligatorio.',
            'descripcion.required' => 'La descripción es obligatoria.',
            'es_ejemplo.boolean' => 'es_ejemplo debe ser 0 o 1.',
            'orden.integer' => 'El orden debe ser un número entero.',
            'orden.min' => 'El orden no puede ser negativo.',
        ])->validate();

        if (array_key_exists('tesseracore_id', $fila)) {
            $idApi = trim($fila['tesseracore_id']);
            Validator::make(['tesseracore_id' => $idApi === '' ? null : $idApi], [
                'tesseracore_id' => ['nullable', 'integer', 'min:1'],
            ])->validate();
            if ($idApi !== '' && MicrositioPolitica::query()->where('tesseracore->policy_id', (int) $idApi)->where('slug', '!=', $validados['slug'])->exists()) {
                throw ValidationException::withMessages(['tesseracore_id' => 'Ese ID de API ya está vinculado a otra política local.']);
            }
            $existente = MicrositioPolitica::query()->where('slug', $validados['slug'])->first();
            $validados['tesseracore'] = $idApi === '' ? null
                : ($existente?->idTesseracore() === (int) $idApi ? $existente->tesseracore : ['policy_id' => (int) $idApi]);
        }

        if ($inventario !== []) {
            $existente = MicrositioPolitica::query()->where('slug', $validados['slug'])->value('inventario_documentos');
            $validados['inventario_documentos'] = array_replace(is_array($existente) ? $existente : (json_decode($existente ?? 'null', true) ?? []), $inventario);
        }

        return $validados;
    }

    /**
     * @param  array<string, string>  $fila
     */
    private function requerido(array $fila, string $campo): string
    {
        $valor = trim((string) ($fila[$campo] ?? ''));

        if ($valor === '') {
            throw ValidationException::withMessages([$campo => 'El campo '.$campo.' es obligatorio.']);
        }

        return $valor;
    }

    private function fecha(string $valor): string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $partes)) {
            return $partes[1].'-'.$partes[2].'-'.$partes[3];
        }

        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $valor, $partes)) {
            return $partes[3].'-'.$partes[2].'-'.$partes[1];
        }

        throw ValidationException::withMessages(['fecha' => 'Use la fecha como AAAA-MM-DD o DD/MM/AAAA.']);
    }

    private function booleano(string $valor): bool
    {
        return in_array(mb_strtolower(trim($valor)), ['1', 'si', 'sí', 'true', 'verdadero'], true);
    }

    private function celda(mixed $valor): mixed
    {
        if (is_bool($valor)) {
            return $valor ? 1 : 0;
        }

        return $valor ?? '';
    }

    private function normalizar(string $texto): string
    {
        return mb_strtolower(trim($texto));
    }
}
