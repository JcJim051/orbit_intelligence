<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class IndicadorTerritorial extends Model
{
    use SoftDeletes;

    public const ESTADOS = [
        'precargado' => 'Precargado',
        'revision_tecnica' => 'En revisión técnica',
        'pendiente_historico' => 'Pendiente de histórico',
        'historico_cargado' => 'Histórico cargado',
        'historico_observado' => 'Histórico con observaciones',
        'historico_validado' => 'Histórico validado',
        'listo_habilitar' => 'Listo para habilitar',
        'activo' => 'Seguimiento periódico activo',
    ];

    public const PERIODICIDADES = [
        'diaria' => 'Diaria (consolidación mensual)',
        'semanal' => 'Semanal (consolidación mensual)',
        'mensual' => 'Mensual',
        'trimestral' => 'Trimestral',
        'cuatrimestral' => 'Cuatrimestral',
        'semestral' => 'Semestral',
        'anual' => 'Anual',
        'combinada' => 'Combinada / por definir',
    ];

    public const UNIDADES_MEDIDA = [
        'Número' => 'Número',
        'Porcentaje' => 'Porcentaje (%)',
        'Tasa' => 'Tasa',
        'Razón' => 'Razón',
        'Índice' => 'Índice',
        'Promedio' => 'Promedio',
        'Pesos' => 'Pesos ($)',
        'Personas' => 'Personas',
        'Hogares' => 'Hogares',
        'Viviendas' => 'Viviendas',
        'Entidades' => 'Entidades',
        'Eventos' => 'Eventos',
        'Casos' => 'Casos',
        'Hectáreas' => 'Hectáreas',
        'Kilómetros' => 'Kilómetros',
        'Metros cuadrados' => 'Metros cuadrados',
        'Días' => 'Días',
        'Horas' => 'Horas',
        'Minutos' => 'Minutos',
    ];

    protected $table = 'indicadores_territoriales';

    protected $fillable = [
        'codigo', 'nombre', 'convencion', 'definicion', 'objetivo', 'dependencia_id', 'dependencia_fuente',
        'area_tematica', 'tipo_indicador', 'unidad_medida', 'formula_calculo', 'variables_calculo',
        'sentido_deseado', 'meta_producto_id', 'indicador_resultado_id',
        'periodicidad_original', 'periodicidad', 'fuente_informacion', 'responsable_informacion',
        'desagregaciones', 'cobertura_geografica', 'linea_base_valor', 'linea_base_periodo',
        'observaciones_tecnicas', 'limitaciones', 'grupo_asignacion', 'estado', 'asignado_a', 'aprobado_por',
        'aprobado_at', 'fuente_importacion', 'fila_fuente', 'url_ficha', 'ficha_tecnica_pdf_path', 'tablero_tipo',
        'tablero_referencia', 'activo',
    ];

    protected function casts(): array
    {
        return [
            'linea_base_valor' => 'decimal:6',
            'aprobado_at' => 'datetime',
            'activo' => 'boolean',
        ];
    }

    public function dependencia(): BelongsTo
    {
        return $this->belongsTo(Dependencia::class);
    }

    public function asignado(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asignado_a');
    }

    public function revisores(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'indicador_territorial_revisores', 'indicador_territorial_id', 'user_id')
            ->withPivot(['asignado_por', 'motivo'])
            ->withTimestamps();
    }

    public function aprobador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobado_por');
    }

    public function asignaciones(): HasMany
    {
        return $this->hasMany(IndicadorTerritorialAsignacion::class)->latest('asignado_at');
    }

    public function datos(): HasMany
    {
        return $this->hasMany(IndicadorTerritorialDato::class)->orderBy('periodo_inicio')->orderBy('periodo');
    }

    public function datosAprobados(): HasMany
    {
        return $this->hasMany(IndicadorTerritorialDato::class)->where('estado', IndicadorTerritorialDato::ESTADO_APROBADO);
    }

    public function metaProducto(): BelongsTo
    {
        return $this->belongsTo(MetaProducto::class);
    }

    public function indicadorResultado(): BelongsTo
    {
        return $this->belongsTo(IndicadorResultado::class);
    }

    public function publicacion(): MorphOne
    {
        return $this->morphOne(SiidPublicacion::class, 'publicable');
    }

    public function etiqueta(): string
    {
        return $this->codigo.' — '.$this->nombre;
    }

    public function fichaTecnicaPdfUrl(): ?string
    {
        return filled($this->ficha_tecnica_pdf_path)
            ? Storage::disk('public')->url($this->ficha_tecnica_pdf_path)
            : null;
    }

    public function actualizarLineaBaseHistorica(): void
    {
        $primero = $this->datos()
            ->where('estado', 'aprobado')
            ->orderByRaw('case when periodo_inicio is null then 1 else 0 end')
            ->orderBy('periodo_inicio')
            ->orderBy('periodo')
            ->first();

        $this->forceFill([
            'linea_base_valor' => $primero?->valor,
            'linea_base_periodo' => $primero?->periodo,
        ])->save();
    }

    public function scopeVisiblePara(Builder $query, User $user): Builder
    {
        if ($user->canCoordinateTerritorialIndicators()) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($user): void {
            $query->where('asignado_a', $user->id)
                ->orWhereHas('revisores', fn (Builder $revisores): Builder => $revisores->whereKey($user->id));
        });
    }

    protected static function booted(): void
    {
        static::created(function (self $indicator): void {
            if (DB::getDriverName() === 'pgsql' && Schema::hasTable('siid_publicacion.publicaciones')) {
                $indicator->publicacion()->firstOrCreate([], [
                    'visible' => false,
                    'destacado' => false,
                    'mostrar_serie' => false,
                ]);
            }
        });
    }
}
