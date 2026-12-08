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
        'hero_eyebrow',
        'hero_enfasis',
        'hero_definicion',
        'hero_imagen_path',
        'hero_imagen_alt',
        'hero_credito',
        'mostrar_mapa',
        'documento_etiqueta',
        'documento_titulo',
        'documento_aprobacion',
        'documento_detalle',
        'documento_fecha',
        'documento_enlace',
        'documento_archivo_path',
        'documento_nombre_archivo',
        'fases_titulo',
        'fases_fuente',
        'fases',
        'tarjetas',
        'documentos_por_pagina',
        'diagnostico_items',
        'diagnostico_texto',
        'diagnostico_caja_titulo',
        'diagnostico_caja_texto',
        'diagnostico_fuente',
        'diagnostico_enlace',
        'diagnostico_archivo_path',
        'diagnostico_nombre_archivo',
        'normas',
        'normas_fuente',
        'inventario',
        'plan_lineas',
        'plan_resumen',
        'plan_bpin',
        'sicode_texto',
        'sicode_url',
        'gobernanza_titulo',
        'gobernanza_intro',
        'gobernanza_fuente',
        'gobernanza_caja_titulo',
        'gobernanza_caja_texto',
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
        'video_titulo',
        'video_descripcion',
        'video_url',
        'video_archivo_path',
        'video_poster_path',
        'video_pie',
        'enlaces_titulo',
        'enlaces_subtitulo',
        'enlaces',
        'mostrar_pendientes',
    ];

    public const IMAGEN_RESPALDO = 'micrositio/plan-estadistico/atardecer-llanero-rio-meta.jpg';

    protected $table = 'micrositio_planes_estadisticos';

    protected $fillable = self::CLAVES;

    protected $attributes = [
        'mostrar_mapa' => true,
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
            'mostrar_mapa' => 'boolean',
            'fases' => 'array',
            'tarjetas' => 'array',
            'diagnostico_items' => 'array',
            'normas' => 'array',
            'inventario' => 'array',
            'plan_lineas' => 'array',
            'icet_figuras' => 'array',
            'enlaces' => 'array',
            'icet_visible' => 'boolean',
            'mostrar_pendientes' => 'boolean',
            'icet_anio_base' => 'integer',
            'icet_anio_comparado' => 'integer',
            'documentos_por_pagina' => 'integer',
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
            'fases', 'tarjetas', 'diagnostico_items', 'normas', 'inventario', 'plan_lineas', 'icet_figuras', 'enlaces' => array_values(is_array($valor) ? $valor : []),
            'mostrar_mapa', 'icet_visible', 'mostrar_pendientes' => (bool) $valor,
            'icet_anio_base', 'icet_anio_comparado', 'documentos_por_pagina' => $valor === null ? null : (int) $valor,
            default => $valor,
        };
    }
}
