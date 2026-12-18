<?php

namespace App\Models;

use Database\Factories\MicrositioPoliticaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MicrositioPolitica extends Model
{
    /** @use HasFactory<MicrositioPoliticaFactory> */
    use HasFactory;

    public const ESTADOS_CICLO = ['adoptada' => 'Adoptada', 'expirada' => 'Expirada', 'en_formulacion' => 'En formulación'];

    public const INVENTARIO = ['documento_tecnico', 'infografia', 'ordenanza_disponible', 'plan_estrategico', 'informe_seguimiento_2025', 'matriz_seguimiento_2025'];

    protected $attributes = ['descripcion' => '', 'estado_ciclo' => 'adoptada'];

    protected $table = 'micrositio_politicas';

    protected $fillable = ['slug', 'nombre', 'descripcion', 'objetivo', 'ordenanza', 'vigencia', 'responsable', 'orden', 'es_ejemplo', 'documentos', 'nombres_documentos', 'estado_ciclo', 'enlace_responsable', 'inventario_documentos', 'tesseracore'];

    protected function casts(): array
    {
        return ['orden' => 'integer', 'es_ejemplo' => 'boolean', 'documentos' => 'array', 'nombres_documentos' => 'array', 'inventario_documentos' => 'array', 'tesseracore' => 'array'];
    }

    public function idTesseracore(): ?int
    {
        $id = $this->tesseracore['policy_id'] ?? null;

        return is_int($id) && $id > 0 ? $id : null;
    }

    public function atributosPublicables(): array
    {
        return $this->only(array_diff($this->getFillable(), ['enlace_responsable', 'inventario_documentos']));
    }
}
