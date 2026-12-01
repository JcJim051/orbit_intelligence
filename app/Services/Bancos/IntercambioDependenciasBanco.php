<?php

namespace App\Services\Bancos;

use App\Enums\TipoDependencia;
use App\Models\Dependencia;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class IntercambioDependenciasBanco
{
    private const COLUMNAS = ['codigo', 'nombre', 'sigla', 'tipo', 'hoja_matriz', 'activo', 'codigo_radicacion'];

    public function exportar(User $actor): string
    {
        $this->autorizar($actor);
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, self::COLUMNAS, ',', '"', '', "\r\n");
        foreach (Dependencia::query()->orderBy('codigo')->get() as $dependencia) {
            $fila = [
                $dependencia->codigo, $dependencia->nombre, $dependencia->sigla ?? '',
                $dependencia->tipo->value, $dependencia->hoja_matriz ?? '',
                $dependencia->activo ? '1' : '0', $dependencia->codigo_radicacion ?? '',
            ];
            fputcsv($stream, array_map($this->protegerCelda(...), $fila), ',', '"', '', "\r\n");
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }

    /** @return array{creadas: int, actualizadas: int} */
    public function importar(User $actor, string $ruta): array
    {
        $this->autorizar($actor);
        if (! is_file($ruta) || filesize($ruta) > 2 * 1024 * 1024) {
            $this->error('Seleccione un archivo CSV de máximo 2 MB.');
        }
        $stream = fopen($ruta, 'rb');
        try {
            if (fread($stream, 3) !== "\xEF\xBB\xBF") {
                rewind($stream);
            }
            $inicio = ftell($stream);
            $primeraLinea = fgets($stream);
            if ($primeraLinea === false) {
                $this->error('El archivo está vacío.');
            }
            $separador = str_contains($primeraLinea, ';') ? ';' : ',';
            fseek($stream, $inicio);
            $columnas = fgetcsv($stream, 0, $separador, '"', '');
            $columnas = array_map(fn ($valor): string => trim((string) $valor, " \t\r\n\xEF\xBB\xBF"), $columnas ?: []);
            if (! in_array('codigo', $columnas, true) || ! in_array('nombre', $columnas, true)
                || count($columnas) !== count(array_unique($columnas))
                || array_diff($columnas, self::COLUMNAS) !== []) {
                $this->error('El CSV debe tener las columnas codigo y nombre. Use el archivo generado con Exportar CSV.');
            }
            $filas = [];
            $numero = 1;
            while (($valores = fgetcsv($stream, 0, $separador, '"', '')) !== false) {
                $numero++;
                if (count(array_filter($valores, fn ($valor): bool => trim((string) $valor) !== '')) === 0) {
                    continue;
                }
                if (count($valores) !== count($columnas)) {
                    $this->error("Fila {$numero}: el número de columnas no coincide con el encabezado.");
                }
                if (count($filas) >= 1000) {
                    $this->error('El archivo no puede superar las 1000 dependencias.');
                }
                $fila = array_combine($columnas, array_map($this->leerCelda(...), $valores));
                if (! mb_check_encoding(implode('', $fila), 'UTF-8')) {
                    $this->error("Fila {$numero}: guarde el archivo como CSV UTF-8.");
                }
                $filas[] = ['numero' => $numero, 'datos' => $fila];
            }
        } finally {
            fclose($stream);
        }
        if ($filas === []) {
            $this->error('El archivo no contiene dependencias para importar.');
        }

        return DB::transaction(function () use ($filas): array {
            $creadas = 0;
            $actualizadas = 0;
            $codigos = [];
            foreach ($filas as $fila) {
                $numero = $fila['numero'];
                $datos = $fila['datos'];
                if (isset($codigos[$datos['codigo']])) {
                    $this->error("Fila {$numero}: el código institucional aparece repetido en el archivo.");
                }
                $codigos[$datos['codigo']] = true;
                $dependencia = Dependencia::withTrashed()->where('codigo', $datos['codigo'])->lockForUpdate()->first();
                if ($dependencia?->trashed()) {
                    $this->error("Fila {$numero}: la dependencia fue eliminada en este sistema. No se restauró ni se modificó.");
                }
                $datos = [
                    'codigo' => $datos['codigo'],
                    'nombre' => $datos['nombre'],
                    'sigla' => $datos['sigla'] ?? $dependencia?->sigla,
                    'tipo' => $datos['tipo'] ?? $dependencia?->tipo?->value ?? TipoDependencia::PorConfirmar->value,
                    'hoja_matriz' => $datos['hoja_matriz'] ?? $dependencia?->hoja_matriz,
                    'activo' => $datos['activo'] ?? ($dependencia?->activo === false ? '0' : '1'),
                    'codigo_radicacion' => filled($datos['codigo_radicacion'] ?? null)
                        ? strtoupper($datos['codigo_radicacion']) : $dependencia?->codigo_radicacion,
                ];
                $validator = Validator::make($datos, [
                    'codigo' => ['required', 'string', 'max:50'],
                    'nombre' => ['required', 'string', 'max:255'],
                    'sigla' => ['nullable', 'string', 'max:120'],
                    'tipo' => ['required', Rule::enum(TipoDependencia::class)],
                    'hoja_matriz' => ['nullable', 'string', 'max:120'],
                    'activo' => ['required', Rule::in(['0', '1'])],
                    'codigo_radicacion' => ['nullable', 'string', 'max:20', 'regex:/^[A-Z0-9-]{4,20}$/',
                        Rule::unique('dependencias', 'codigo_radicacion')->ignore($dependencia?->id)],
                ], [
                    'required' => 'El campo :attribute es obligatorio.',
                    'max' => 'El campo :attribute supera el tamaño permitido.',
                    'tipo.enum' => 'El tipo debe ser central, descentralizado o por_confirmar.',
                    'activo.in' => 'El campo activo debe ser 1 o 0.',
                    'codigo_radicacion.regex' => 'El código de radicación debe tener de 4 a 20 letras, números o guiones.',
                    'codigo_radicacion.unique' => 'El código de radicación ya está asignado a otra dependencia.',
                ]);
                if ($validator->fails()) {
                    $this->error("Fila {$numero}: ".implode(' ', $validator->errors()->all()));
                }
                $datos['activo'] = $datos['activo'] === '1';
                if ($dependencia instanceof Dependencia) {
                    $dependencia->update($datos);
                    $actualizadas++;
                } else {
                    Dependencia::create($datos);
                    $creadas++;
                }
            }

            return ['creadas' => $creadas, 'actualizadas' => $actualizadas];
        });
    }

    private function autorizar(User $actor): void
    {
        abort_unless($actor->active && $actor->puedeAsignarCodigoRadicacion(), 403);
    }

    private function protegerCelda(string $valor): string
    {
        return preg_match("/^[=+@'\\-\t\r]/", $valor) === 1 ? "'".$valor : $valor;
    }

    private function leerCelda(?string $valor): string
    {
        $valor = (string) $valor;
        if (str_starts_with($valor, "'") && preg_match("/^[=+@'\\-\t\r]/", substr($valor, 1)) === 1) {
            $valor = substr($valor, 1);
        }

        return trim($valor);
    }

    private function error(string $mensaje): never
    {
        throw ValidationException::withMessages(['archivo' => $mensaje]);
    }
}
