<?php

namespace App\Models;

use Database\Factories\MicrositioPlanEstadisticoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MicrositioPlanEstadistico extends Model
{
    /** @use HasFactory<MicrositioPlanEstadisticoFactory> */
    use HasFactory;

    public const CLAVES = [
        'hero_titulo',
        'hero_definicion',
        'hero_boton',
        'hero_boton_ancla',
        'hero_imagen_path',
        'hero_imagen_alt',
        'hero_credito',
        'documento_etiqueta',
        'documento_titulo',
        'documento_aprobacion',
        'documento_fecha',
        'documento_enlace',
        'documento_archivo_path',
        'documento_nombre_archivo',
        'accesos',
        'fases_titulo',
        'fases',
        'diagnostico_texto',
        'diagnostico_enlace',
        'diagnostico_archivo_path',
        'diagnostico_nombre_archivo',
        'normas',
        'inventario',
        'sicode_texto',
        'sicode_url',
        'gobernanza_titulo',
        'gobernanza_acto',
        'gobernanza_miembros',
        'icet_visible',
        'icet_titulo',
        'icet_texto',
        'icet_enlace',
        'icet_enlace_texto',
        'icet_fuente',
        'icet_boletin_url',
        'icet_boletin_texto',
        'icet_anio_base',
        'icet_anio_comparado',
        'icet_figuras',
        'glosario',
        'mostrar_pendientes',
    ];

    public const IMAGEN_RESPALDO = 'micrositio/plan-estadistico/atardecer-llanero-rio-meta.jpg';

    protected $table = 'micrositio_planes_estadisticos';

    protected $fillable = self::CLAVES;

    protected $attributes = [
        'icet_visible' => true,
        'mostrar_pendientes' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'documento_fecha' => 'date',
            'accesos' => 'array',
            'fases' => 'array',
            'normas' => 'array',
            'inventario' => 'array',
            'icet_figuras' => 'array',
            'glosario' => 'array',
            'icet_visible' => 'boolean',
            'mostrar_pendientes' => 'boolean',
            'icet_anio_base' => 'integer',
            'icet_anio_comparado' => 'integer',
        ];
    }

    /**
     * Contenido inicial confirmado. Lo no confirmado queda vacío para mostrarse como [PENDIENTE].
     *
     * @return array<string, mixed>
     */
    public static function semilla(): array
    {
        return [
            'hero_titulo' => 'Plan Estadístico Departamental del Meta',
            'hero_definicion' => '',
            'hero_boton' => 'Ver documento',
            'hero_boton_ancla' => 'documento-destacado',
            'hero_imagen_path' => self::IMAGEN_RESPALDO,
            'hero_imagen_alt' => 'Atardecer llanero en el río Meta',
            'hero_credito' => 'Foto: Jairo Alexis Torres Daza 22 · CC BY-SA 4.0 · Wikimedia Commons',
            'documento_etiqueta' => 'Documento destacado',
            'documento_titulo' => 'Documento de formulación del PET — Plan Estadístico Departamental del Meta',
            'documento_aprobacion' => 'Aprobado por el DANE',
            'documento_fecha' => null,
            'documento_enlace' => null,
            'documento_archivo_path' => null,
            'documento_nombre_archivo' => null,
            'accesos' => [
                ['clave' => 'diagnostico', 'etiqueta' => 'Diagnóstico', 'icono' => 'diagnostico', 'ancla' => 'diagnostico', 'orden' => 1],
                ['clave' => 'marco-juridico', 'etiqueta' => 'Marco jurídico', 'icono' => 'juridico', 'ancla' => 'marco-juridico', 'orden' => 2],
                ['clave' => 'documentos', 'etiqueta' => 'Documentos', 'icono' => 'documentos', 'ancla' => 'documentos', 'orden' => 3],
                ['clave' => 'inventario', 'etiqueta' => 'Inventario de información estadística', 'icono' => 'inventario', 'ancla' => 'inventario', 'orden' => 4],
                ['clave' => 'glosario', 'etiqueta' => 'Glosario', 'icono' => 'glosario', 'ancla' => 'glosario', 'orden' => 5],
            ],
            'fases_titulo' => 'Fases',
            'fases' => [
                ['titulo' => 'Formulación', 'descripcion' => '', 'orden' => 1],
                ['titulo' => 'Implementación', 'descripcion' => '', 'orden' => 2],
                ['titulo' => 'Seguimiento', 'descripcion' => '', 'orden' => 3],
                ['titulo' => 'Evaluación', 'descripcion' => '', 'orden' => 4],
            ],
            'diagnostico_texto' => '',
            'diagnostico_enlace' => null,
            'diagnostico_archivo_path' => null,
            'diagnostico_nombre_archivo' => null,
            'normas' => [
                ['grupo' => 'Departamental', 'norma' => 'Ordenanza 652 de 2008', 'anio' => '2008', 'descripcion' => 'Crea el SIID', 'enlace' => '', 'orden' => 1],
                ['grupo' => 'Departamental', 'norma' => 'Ordenanza 744 de 2010', 'anio' => '2010', 'descripcion' => 'Modifica la Ordenanza 652', 'enlace' => '', 'orden' => 2],
                ['grupo' => 'Departamental', 'norma' => 'Acto de adopción del Plan Estadístico Departamental — [PENDIENTE]', 'anio' => '', 'descripcion' => '', 'enlace' => '', 'orden' => 3],
                ['grupo' => 'Nacional', 'norma' => 'Resolución 2337 de 2023', 'anio' => '2023', 'descripcion' => 'Adopta el Plan Estadístico Nacional 2023-2027', 'enlace' => 'http://sen.gov.co/conozca-el-sen/instrumentos/planificacion-articulacion-estadistica/plan-estadistico-nacional-2023-2027', 'orden' => 4],
            ],
            'inventario' => [
                ['titulo' => 'Operaciones estadísticas', 'conteo' => null, 'detalle' => '', 'orden' => 1],
                ['titulo' => 'Registros administrativos', 'conteo' => null, 'detalle' => '', 'orden' => 2],
                ['titulo' => 'Demanda de información', 'conteo' => null, 'detalle' => '', 'orden' => 3],
            ],
            'sicode_texto' => 'Consultar SICODE',
            'sicode_url' => 'https://inventariosen.dane.gov.co/ooee/consulta_ooee',
            'gobernanza_titulo' => 'Comité técnico del SIID',
            'gobernanza_acto' => '',
            'gobernanza_miembros' => '',
            'icet_visible' => true,
            'icet_titulo' => 'ICET',
            'icet_texto' => 'Índice de Capacidad Estadística Territorial del departamento del Meta, según el boletín DANE ICET 2024 (Tabla 11).',
            'icet_enlace' => 'https://sitios.dane.gov.co/VisorICET',
            'icet_enlace_texto' => 'Visor ICET',
            'icet_fuente' => 'DANE, Boletín técnico ICET 2024, Tabla 11.',
            'icet_boletin_url' => 'https://www.dane.gov.co/files/operaciones/ICET/bol-ICET-2024.pdf',
            'icet_boletin_texto' => 'Boletín ICET 2024 (PDF)',
            'icet_anio_base' => 2023,
            'icet_anio_comparado' => 2024,
            'icet_figuras' => [
                ['indicador' => 'ICET', 'valor_base' => 54, 'valor_comparado' => 58],
                ['indicador' => 'Entorno institucional', 'valor_base' => 76, 'valor_comparado' => 69],
                ['indicador' => 'Infraestructura', 'valor_base' => 63, 'valor_comparado' => 63],
                ['indicador' => 'Metodología estadística', 'valor_base' => 51, 'valor_comparado' => 56],
                ['indicador' => 'Accesibilidad y uso', 'valor_base' => 26, 'valor_comparado' => 46],
            ],
            'glosario' => [
                ['termino' => '', 'definicion' => '', 'orden' => 1],
            ],
            'mostrar_pendientes' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function atributosPublicables(): array
    {
        $atributos = [];

        foreach (self::CLAVES as $clave) {
            $atributos[$clave] = $this->valorPublicable($clave);
        }

        return $atributos;
    }

    private function valorPublicable(string $clave): mixed
    {
        $valor = $this->getAttribute($clave);

        return match ($clave) {
            'documento_fecha' => $this->documento_fecha?->toDateString(),
            'accesos', 'fases', 'normas', 'inventario', 'icet_figuras', 'glosario' => array_values(is_array($valor) ? $valor : []),
            'icet_visible', 'mostrar_pendientes' => (bool) $valor,
            'icet_anio_base', 'icet_anio_comparado' => $valor === null ? null : (int) $valor,
            default => $valor,
        };
    }
}
