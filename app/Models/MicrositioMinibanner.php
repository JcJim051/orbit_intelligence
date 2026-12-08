<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MicrositioMinibanner extends Model
{
    protected $table = 'micrositio_minibanners';

    protected $fillable = [
        'titulo',
        'url',
        'nueva_pestana',
        'imagen_path',
        'icono',
        'icono_path',
        'color_circulo',
        'color_modo',
        'credito',
        'orden',
        'activo',
    ];

    protected $attributes = [
        'nueva_pestana' => false,
        'activo' => true,
        'orden' => 0,
        'color_circulo' => '#008C3A',
        'color_modo' => 'verde',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nueva_pestana' => 'boolean',
            'activo' => 'boolean',
            'orden' => 'integer',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function atributosPublicables(): array
    {
        return [
            'titulo' => $this->titulo,
            'url' => $this->url,
            'nueva_pestana' => (bool) $this->nueva_pestana,
            'imagen_path' => $this->imagen_path,
            'icono' => $this->icono,
            'icono_path' => $this->icono_path,
            'color_circulo' => $this->color_circulo ?: '#008C3A',
            'credito' => $this->credito,
            'orden' => (int) $this->orden,
            'activo' => (bool) $this->activo,
        ];
    }
}
