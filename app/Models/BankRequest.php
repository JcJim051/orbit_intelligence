<?php

namespace App\Models;

use App\Enums\BankRequestFileKind;
use App\Enums\BankRequestStatus;
use App\Services\Bancos\HorarioRecepcionBanco;
use Database\Factories\BankRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class BankRequest extends Model
{
    /** @use HasFactory<BankRequestFactory> */
    use HasFactory;

    protected $fillable = [
        'fecha_radicacion',
        'reference',
        'numero_seguimiento',
        'dependencia_id',
        'secretariat',
        'procedure_type',
        'budget_mode',
        'contract_type',
        'contract_reference',
        'subject',
        'official_name',
        'email',
        'status',
        'file_path',
        'original_filename',
        'file_mime_type',
        'file_size',
    ];

    protected $hidden = ['contract_reference'];

    protected function casts(): array
    {
        return [
            'fecha_radicacion' => 'date',
            'status' => BankRequestStatus::class,
            'file_size' => 'integer',
        ];
    }

    public function fechaRadicacionEfectiva(): ?Carbon
    {
        return $this->fecha_radicacion ?? $this->created_at?->copy()->timezone(HorarioRecepcionBanco::ZONA_HORARIA)->startOfDay();
    }

    public function dependencia(): BelongsTo
    {
        return $this->belongsTo(Dependencia::class)->withTrashed();
    }

    public function files(): HasMany
    {
        return $this->hasMany(BankRequestFile::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(BankRequestEvent::class);
    }

    /** @return list<BankRequestFile> */
    public function documentosProyecto(): array
    {
        $tipos = BankRequestFileKind::documentosPorTramite($this->procedure_type);
        if (! $tipos) {
            return [];
        }

        $archivos = $this->files->sortByDesc('version')->unique('kind')->keyBy(fn (BankRequestFile $archivo): string => $archivo->kind->value);

        return collect($tipos)
            ->map(fn (BankRequestFileKind $tipo): ?BankRequestFile => $archivos->get($tipo->value))
            ->filter()->values()->all();
    }

    public function archivoActual(BankRequestFileKind $kind): ?BankRequestFile
    {
        return $this->files()
            ->where('kind', $kind)
            ->orderByDesc('version')
            ->orderByDesc('id')
            ->first();
    }

    public function archivoVigente(BankRequestFileKind $kind): ?BankRequestFile
    {
        if ($kind === BankRequestFileKind::Firmado && ! in_array($this->status, [BankRequestStatus::Firmado, BankRequestStatus::Radicado], true)) {
            return null;
        }

        $archivo = $this->archivoActual($kind);
        if ($kind === BankRequestFileKind::Anexo && $archivo) {
            $formato = $this->archivoActual(BankRequestFileKind::Formato);
            if ($formato && $archivo->version !== $formato->version) {
                return null;
            }
        }

        return $archivo;
    }
}
