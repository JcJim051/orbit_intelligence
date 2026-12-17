<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MicrositioPublicacion extends Model
{
    public const TIPOS = ['Anuario', 'Ficha municipal', 'Ficha metodológica', 'Cartografía', 'Boletín', 'Plan Estadístico', 'Estudio', 'Infografía'];

    protected $table = 'micrositio_publicaciones';

    protected $fillable = [
        'tipo',
        'titulo',
        'fecha',
        'resumen',
        'grupo',
        'enlace',
        'archivo_path',
        'nombre_archivo',
        'es_ejemplo',
        'orden',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'es_ejemplo' => 'boolean',
            'orden' => 'integer',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function atributosPublicables(): array
    {
        return [
            'tipo' => $this->tipo,
            'titulo' => $this->titulo,
            'fecha' => $this->fecha?->toDateString(),
            'resumen' => $this->resumen,
            'grupo' => $this->grupo,
            'enlace' => $this->enlace,
            'archivo_path' => $this->archivo_path,
            'nombre_archivo' => $this->nombre_archivo,
            'es_ejemplo' => (bool) $this->es_ejemplo,
            'orden' => (int) $this->orden,
        ];
    }
}
