<?php

namespace App\Services\Bancos;

use Exception;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use ZipArchive;

class PlantillaCpsMasivo
{
    public const array REGLAS = ['required', 'file', 'extensions:xlsx', 'max:2048'];

    public function descargar(): void
    {
        $writer = new Writer;
        $writer->openToFile('php://output');
        $writer->addRow(Row::fromValues(['Cédula', 'Nombre'], (new Style)->setFontBold()));
        $texto = (new Style)->setFormat('@');
        for ($fila = 0; $fila < 100; $fila++) {
            $writer->addRow(new Row([new StringCell('', $texto), new StringCell('', $texto)]));
        }
        $writer->close();
    }

    /** @return array{personas: int, errores: list<string>} */
    public function revisar(UploadedFile $archivo): array
    {
        $ruta = $archivo->getPathname();
        if (! $this->archivoAcotado($ruta)) {
            return ['personas' => 0, 'errores' => ['Adjunte una plantilla Excel .xlsx válida de hasta 2 MB.']];
        }

        $opciones = new Options;
        $opciones->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $lector = new Reader($opciones);
        try {
            $lector->open($ruta);
            foreach ($lector->getSheetIterator() as $hoja) {
                return $this->revisarFilas($hoja->getRowIterator());
            }
        } catch (Exception) {
            return ['personas' => 0, 'errores' => ['No se pudo leer la plantilla Excel.']];
        } finally {
            $lector->close();
        }

        return ['personas' => 0, 'errores' => ['La plantilla no contiene una hoja de personas.']];
    }

    /** @param iterable<int, Row> $filas
     * @return array{personas: int, errores: list<string>}
     */
    private function revisarFilas(iterable $filas): array
    {
        $cedulas = [];
        $errores = [];
        $encabezado = false;
        foreach ($filas as $numero => $fila) {
            if ($numero > 5001) {
                $errores[] = 'La plantilla admite hasta 5.000 filas de personas.';
                break;
            }
            $celdaCedula = $fila->getCellAtIndex(0);
            $celdaNombre = $fila->getCellAtIndex(1);
            $valorCedula = $celdaCedula?->getValue();
            $valorNombre = $celdaNombre?->getValue();
            $cedula = is_string($valorCedula) || is_int($valorCedula) ? trim((string) $valorCedula) : '';
            $nombre = is_string($valorNombre) ? trim($valorNombre) : '';

            if (! $encabezado) {
                if (! in_array(mb_strtolower($cedula), ['cédula', 'cedula'], true) || mb_strtolower($nombre) !== 'nombre') {
                    return ['personas' => 0, 'errores' => ['La primera fila debe tener los encabezados Cédula y Nombre.']];
                }
                $encabezado = true;

                continue;
            }

            if (in_array($valorCedula, [null, ''], true) && in_array($valorNombre, [null, ''], true)) {
                continue;
            }

            $error = match (true) {
                $celdaCedula instanceof FormulaCell || ! preg_match('/\A[0-9]{1,150}\z/', $cedula) => 'ingrese una cédula válida.',
                $celdaNombre instanceof FormulaCell || $nombre === '' || mb_strlen($nombre) > 150 => 'ingrese el nombre (máximo 150 caracteres).',
                isset($cedulas['id:'.$cedula]) => 'la cédula está repetida.',
                default => null,
            };
            if ($error !== null) {
                $errores[] = "Fila {$numero}: {$error}";
                if (count($errores) === 20) {
                    $errores[] = 'Corrija las filas indicadas y vuelva a validar la plantilla.';
                    break;
                }
            } else {
                $cedulas['id:'.$cedula] = true;
            }
        }

        if ($cedulas === [] && $errores === []) {
            $errores[] = 'Ingrese al menos una persona en la plantilla.';
        }

        return ['personas' => count($cedulas), 'errores' => $errores];
    }

    private function archivoAcotado(string $ruta): bool
    {
        $zip = new ZipArchive;
        if ($zip->open($ruta, ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            $tamano = 0;
            for ($indice = 0; $indice < $zip->numFiles; $indice++) {
                $tamano += $zip->statIndex($indice)['size'] ?? 0;
                if ($tamano > 20 * 1024 * 1024) {
                    return false;
                }
            }

            return $zip->locateName('xl/workbook.xml') !== false;
        } finally {
            $zip->close();
        }
    }
}
