<?php

namespace App\Services\Intelligence\ReporteSectorial;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\ReaderInterface;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use PhpOffice\PhpSpreadsheet\Reader\Xls as XlsReader;

/**
 * Lee la pasiva del PCT (InfMesPptoCDP) en .xls, .xlsx o .csv.
 * Detecta la fila de encabezados y traduce las columnas según config('reporte_sectorial.pasiva.columnas').
 */
class LectorPasiva
{
    /**
     * @return list<array{fila: int, valores: array<string, mixed>}>
     */
    public function leer(string $ruta, string $extension): array
    {
        $mapa = null;
        $filas = [];
        $numero = 0;
        $filaAnterior = null;
        $limiteBusqueda = (int) config('reporte_sectorial.pasiva.filas_busqueda_encabezado', 20);

        foreach ($this->filas($ruta, strtolower($extension)) as $valores) {
            $numero++;

            if ($mapa === null) {
                $mapa = $this->mapaEncabezados($valores, $filaAnterior);

                if ($mapa === null && $numero >= $limiteBusqueda) {
                    break;
                }

                $filaAnterior = $valores;

                continue;
            }

            $registro = [];

            foreach ($mapa as $campo => $indice) {
                $registro[$campo] = $valores[$indice] ?? null;
            }

            $identificacion = trim((string) ($registro['identificacion'] ?? ''));

            if ($identificacion === '') {
                continue;
            }

            $fuenteSeparada = trim((string) ($registro['fuente_separada'] ?? ''));
            $registro['identificacion'] = $this->identificacionNormalizada($identificacion, $fuenteSeparada);

            unset($registro['fuente_separada']);
            $filas[] = ['fila' => $numero, 'valores' => $registro];
        }

        if ($mapa === null) {
            throw ValidationException::withMessages([
                'archivo' => 'No se encontró la fila de encabezados de la pasiva. Se esperaba una columna "IDENTIFICACIÓN PRESUPUESTAL" y las columnas de valores (INICIAL, DEFINITIVA, CERTIFICADOS, COMPROMISOS, OBLIGACIONES, PAGOS).',
            ]);
        }

        return $filas;
    }

    public static function numero(mixed $valor): float
    {
        if ($valor === null || $valor === '') {
            return 0.0;
        }

        if (is_int($valor) || is_float($valor)) {
            return round((float) $valor, 2);
        }

        $texto = preg_replace('/[^\d,.\-]/', '', (string) $valor) ?? '';

        if ($texto === '' || $texto === '-') {
            return 0.0;
        }

        $ultimaComa = strrpos($texto, ',');
        $ultimoPunto = strrpos($texto, '.');

        if ($ultimaComa !== false && ($ultimoPunto === false || $ultimaComa > $ultimoPunto)) {
            $texto = str_replace(['.', ','], ['', '.'], $texto);
        } else {
            $texto = str_replace(',', '', $texto);
        }

        return round((float) $texto, 2);
    }

    /**
     * @param  list<mixed>  $valores
     * @return array<string, int>|null
     */
    private function mapaEncabezados(array $valores, ?array $filaAnterior = null): ?array
    {
        $normalizados = array_map(fn (mixed $valor): string => $this->normalizar((string) $valor), $valores);
        $normalizadosAnteriores = array_map(fn (mixed $valor): string => $this->normalizar((string) $valor), $filaAnterior ?? []);
        $columnas = max(count($normalizados), count($normalizadosAnteriores));

        $mapa = [];

        foreach (config('reporte_sectorial.pasiva.columnas') as $campo => $alias) {
            foreach ((array) $alias as $nombre) {
                $indice = $this->indiceEncabezado(
                    $this->normalizar($nombre),
                    $normalizados,
                    $normalizadosAnteriores,
                    $columnas,
                );

                if ($indice !== false) {
                    $mapa[$campo] = $indice;

                    break;
                }
            }
        }

        foreach (config('reporte_sectorial.pasiva.obligatorias') as $obligatoria) {
            if (! array_key_exists($obligatoria, $mapa)) {
                return null;
            }
        }

        return $mapa;
    }

    /**
     * @param  list<string>  $actuales
     * @param  list<string>  $anteriores
     */
    private function indiceEncabezado(string $buscado, array $actuales, array $anteriores, int $columnas): int|false
    {
        for ($indice = 0; $indice < $columnas; $indice++) {
            $actual = $actuales[$indice] ?? '';
            $anterior = $anteriores[$indice] ?? '';
            $combinado = trim($anterior.' '.$actual);

            if (in_array($buscado, array_filter([$actual, $anterior, $combinado]), true)) {
                return $indice;
            }
        }

        return false;
    }

    private function identificacionNormalizada(string $identificacion, string $fuenteSeparada): string
    {
        if (str_contains($identificacion, ' - ')) {
            return $identificacion;
        }

        if ($fuenteSeparada === '' && preg_match(
            '/^(?<rubro>[\d.]+)\s{2,}.*\s{2,}(?<fuente>[0-9A-Za-z]{1,6})\s*$/u',
            $identificacion,
            $partes,
        ) === 1) {
            $identificacion = $partes['rubro'];
            $fuenteSeparada = $partes['fuente'];
        }

        return '00 - '.$identificacion.($fuenteSeparada !== '' ? ' - '.$fuenteSeparada : '');
    }

    private function normalizar(string $texto): string
    {
        return (string) Str::of(Str::ascii($texto))->upper()->replaceMatches('/\s+/', ' ')->trim();
    }

    private function reader(string $ruta, string $extension): ReaderInterface
    {
        if ($extension === 'xlsx') {
            return new XlsxReader;
        }

        if (in_array($extension, ['csv', 'txt'], true)) {
            return new CsvReader($this->opcionesCsv($this->delimitador($ruta)));
        }

        throw ValidationException::withMessages([
            'archivo' => 'Formato no admitido. Cargue la pasiva del PCT como .xls, .xlsx o .csv.',
        ]);
    }

    /**
     * @return \Generator<int, list<mixed>>
     */
    private function filas(string $ruta, string $extension): \Generator
    {
        if ($extension === 'xls') {
            $reader = new XlsReader;
            $reader->setReadDataOnly(true);
            $libro = $reader->load($ruta);

            try {
                foreach ($libro->getSheet(0)->toArray(null, true, true, false) as $fila) {
                    yield array_values($fila);
                }
            } finally {
                $libro->disconnectWorksheets();
                unset($libro);
            }

            return;
        }

        $reader = $this->reader($ruta, $extension);
        $reader->open($ruta);

        try {
            foreach ($reader->getSheetIterator() as $hoja) {
                foreach ($hoja->getRowIterator() as $row) {
                    yield array_map(
                        fn (mixed $valor): mixed => $valor instanceof Cell ? $valor->getValue() : $valor,
                        $row->toArray(),
                    );
                }

                break;
            }
        } finally {
            $reader->close();
        }
    }

    /**
     * Compatible con openspout 4 (opciones mutables) y 5 (opciones readonly por constructor).
     */
    private function opcionesCsv(string $delimitador): CsvOptions
    {
        if ((new \ReflectionClass(CsvOptions::class))->getConstructor() !== null) {
            return new CsvOptions(FIELD_DELIMITER: $delimitador);
        }

        $opciones = new CsvOptions;
        $opciones->FIELD_DELIMITER = $delimitador;

        return $opciones;
    }

    private function delimitador(string $ruta): string
    {
        $muestra = (string) file_get_contents($ruta, false, null, 0, 8192);
        $conteos = [';' => substr_count($muestra, ';'), ',' => substr_count($muestra, ','), "\t" => substr_count($muestra, "\t")];
        arsort($conteos);

        return (string) array_key_first($conteos);
    }
}
