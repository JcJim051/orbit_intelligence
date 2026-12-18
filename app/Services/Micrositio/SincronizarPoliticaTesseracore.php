<?php

namespace App\Services\Micrositio;

use App\Models\MicrositioPolitica;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class SincronizarPoliticaTesseracore
{
    public function sincronizar(MicrositioPolitica $politica, bool $actualizarPublicacion = false, ?int $idApi = null): void
    {
        $idApi ??= $politica->idTesseracore();
        if ($idApi === null || $idApi < 1) {
            throw ValidationException::withMessages(['tesseracore' => 'Esta política no tiene un ID de API vinculado.']);
        }

        if ($this->segundosDeEspera() > 0) {
            throw ValidationException::withMessages(['tesseracore' => 'La API solicitó esperar antes de consultar de nuevo. Se conserva la información anterior.']);
        }

        $lock = Cache::lock('tesseracore:politica:'.$politica->getKey(), 120);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['tesseracore' => 'Esta política ya se está sincronizando. Espere a que termine.']);
        }

        try {
            $datos = $this->descargar($idApi);
            $ficha = $datos['policy'];
            DB::transaction(function () use ($politica, $ficha, $datos, $actualizarPublicacion): void {
                $politica->update([
                    'nombre' => $ficha['name'],
                    'objetivo' => $ficha['generalObjective'],
                    'ordenanza' => $ficha['ordinance'],
                    'vigencia' => $ficha['validityStart'].' a '.$ficha['validityEnd'],
                    'responsable' => collect($ficha['leaderDepartments'])->pluck('name')->implode(', ') ?: $ficha['leadEntity'],
                    'estado_ciclo' => $ficha['validityEnd'] < now()->year ? 'expirada' : 'adoptada',
                    'es_ejemplo' => false,
                    'tesseracore' => $datos,
                ]);
                if ($actualizarPublicacion) {
                    app(PublicadorMicrositio::class)->actualizarPoliticaDesdeApi($politica);
                }
            });
        } finally {
            $lock->release();
        }
    }

    public function segundosDeEspera(): int
    {
        return max(0, (int) Cache::get('tesseracore:reintentar-en', 0) - now()->timestamp);
    }

    /** @return array<string, mixed> */
    private function descargar(int $idApi): array
    {
        $inicio = microtime(true);
        $base = '/policies/'.$idApi;
        $respuestas = $this->consultar([
            'ficha' => $base,
            'marco' => $base.'/strategic-framework',
            'indicadores' => $base.'/indicators',
            'finanzas' => $base.'/financial-summary',
        ]);
        $foto = $respuestas['ficha']['generatedAt'];
        foreach ($respuestas as $respuesta) {
            $this->mismaFoto($respuesta, $foto);
        }
        $ficha = $respuestas['ficha']['policy'] ?? [];
        Validator::make($ficha, [
            'id' => ['required', 'integer', 'in:'.$idApi],
            'name' => ['required', 'string', 'max:200'],
            'ordinance' => ['present', 'nullable', 'string', 'max:255'],
            'generalObjective' => ['present', 'nullable', 'string', 'max:10000'],
            'validityStart' => ['required', 'integer', 'min:1900', 'max:2200'],
            'validityEnd' => ['required', 'integer', 'gte:validityStart', 'max:2200'],
            'adoptionDate' => ['present', 'nullable', 'date'],
            'leadEntity' => ['present', 'nullable', 'string'],
            'leaderDepartments' => ['present', 'array'],
            'leaderDepartments.*.name' => ['required', 'string'],
            'counts.indicators' => ['required', 'integer', 'min:0', 'max:1000'],
        ])->validate();
        foreach (['marco', 'indicadores', 'finanzas'] as $clave) {
            if (($respuestas[$clave]['policyId'] ?? null) !== $idApi) {
                $this->incompleto();
            }
        }
        foreach (['strategicObjectives', 'strategicAxes', 'guidelines', 'actions'] as $clave) {
            if (! isset($respuestas['marco'][$clave]) || ! is_array($respuestas['marco'][$clave])) {
                $this->incompleto();
            }
        }
        $indicadores = $respuestas['indicadores']['indicators'] ?? null;
        if (! is_array($indicadores) || count($indicadores) !== $ficha['counts']['indicators']
            || ! is_array($respuestas['finanzas']['years'] ?? null)
            || ! is_array($respuestas['indicadores']['impactIndicators'] ?? null)) {
            $this->incompleto();
        }
        $ids = [];
        foreach ($indicadores as $indicador) {
            Validator::make($indicador, [
                'id' => ['required', 'integer', 'min:1'],
                'name' => ['required', 'string'],
                'targets' => ['present', 'array'],
                'targets.*.actionId' => ['required', 'integer'],
                'targets.*.goalsByYear' => ['present', 'array'],
            ])->validate();
            $ids[] = $indicador['id'];
        }
        if (count(array_unique($ids)) !== count($ids)) {
            $this->incompleto();
        }
        $anios = collect($respuestas['finanzas']['years'])->pluck('year')->push(now()->year)
            ->map(fn ($anio): int => (int) $anio)->filter(fn (int $anio): bool => $anio >= 2000 && $anio <= now()->year)
            ->unique()->sort()->values();
        $rutas = [];
        foreach ($anios as $anio) {
            foreach ([1, 2] as $semestre) {
                $rutas[$anio.'-'.$semestre] = '/approved-progress?'.http_build_query([
                    'year' => $anio, 'semester' => $semestre, 'policyId' => $idApi,
                ]);
            }
        }
        $aprobados = [];
        $avances = [];
        foreach (array_chunk($rutas, 3, true) as $lote) {
            if (microtime(true) - $inicio > 25) {
                throw ValidationException::withMessages(['tesseracore' => 'La API está tardando demasiado. Se conservó la información anterior.']);
            }
            foreach ($this->consultar($lote) as $periodo => $reporte) {
                $this->mismaFoto($reporte, $foto);
                [$anio, $semestre] = array_map('intval', explode('-', $periodo));
                Validator::make($reporte, [
                    'year' => ['required', 'integer', 'in:'.$anio],
                    'semester' => ['required', 'integer', 'in:'.$semestre],
                    'policies' => ['present', 'array', 'max:1'],
                    'policies.*.id' => ['required', 'integer', 'in:'.$idApi],
                    'policies.*.indicators' => ['present', 'array'],
                    'policies.*.indicators.*.id' => ['required', 'integer', 'distinct'],
                    'policies.*.indicators.*.name' => ['required', 'string'],
                    'policies.*.indicators.*.periods' => ['present', 'array'],
                    'policies.*.indicators.*.periods.*.year' => ['required', 'integer', 'in:'.$anio],
                    'policies.*.indicators.*.progress' => ['present', 'array'],
                    'policies.*.indicators.*.financial' => ['required', 'array'],
                    'totals.indicators' => ['required', 'integer', 'min:0'],
                    'totals.approvedPeriods' => ['required', 'integer', 'min:0'],
                    'totals.executed' => ['present', 'nullable', 'numeric'],
                ])->validate();
                $items = $reporte['policies'][0]['indicators'] ?? [];
                if (count($items) !== $reporte['totals']['indicators']) {
                    $this->incompleto();
                }
                foreach ($items as $indicador) {
                    if (! in_array($indicador['id'], $ids, true)) {
                        $this->incompleto();
                    }
                    $id = $indicador['id'];
                    $avances[$id] ??= ['periods' => [], 'progress' => []];
                    $avances[$id]['periods'] = [...$avances[$id]['periods'], ...$indicador['periods']];
                    $avances[$id]['progress'] = [...$avances[$id]['progress'], ...$indicador['progress']];
                }
                $aprobados[$periodo] = $reporte;
            }
        }

        return [
            'policy_id' => $idApi,
            'generated_at' => $foto,
            'synced_at' => now()->toIso8601String(),
            'policy' => $ficha,
            'framework' => $respuestas['marco'],
            'indicators' => $indicadores,
            'impact_indicators' => $respuestas['indicadores']['impactIndicators'],
            'technical_progress' => $avances,
            'approved_progress' => $aprobados,
            'financial_summary' => $respuestas['finanzas'],
        ];
    }

    /** @param array<string|int, string> $rutas @return array<string|int, array<string, mixed>> */
    private function consultar(array $rutas): array
    {
        $base = rtrim((string) config('services.tesseracore.url'), '/');
        try {
            $respuestas = Http::pool(function (Pool $pool) use ($rutas, $base): array {
                $peticiones = [];
                foreach ($rutas as $nombre => $ruta) {
                    $peticiones[] = $pool->as((string) $nombre)->acceptJson()->connectTimeout(3)->timeout(10)
                        ->withOptions(['allow_redirects' => false, 'verify' => config('services.tesseracore.ca_bundle') ?: true])->get($base.$ruta);
                }

                return $peticiones;
            });
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['tesseracore' => 'No se pudo conectar con Tesseracore. Se conservó la información anterior; intente más tarde.']);
        }
        $datos = [];
        foreach ($respuestas as $nombre => $respuesta) {
            if (! $respuesta instanceof Response) {
                if ($respuesta instanceof Throwable) {
                    report($respuesta);
                }
                throw ValidationException::withMessages(['tesseracore' => 'Tesseracore no respondió a tiempo. Se conservó la información anterior.']);
            }
            if (in_array($respuesta->status(), [429, 503], true)) {
                $retryAfter = $respuesta->header('Retry-After');
                if ($respuesta->status() === 429 || filled($retryAfter)) {
                    $segundos = ctype_digit((string) $retryAfter) ? max(1, (int) $retryAfter)
                        : max(1, (strtotime((string) $retryAfter) ?: (now()->timestamp + 60)) - now()->timestamp);
                    Cache::put('tesseracore:reintentar-en', now()->timestamp + $segundos, $segundos);
                }
                throw ValidationException::withMessages(['tesseracore' => 'Tesseracore no está disponible temporalmente o limitó las consultas. Espere e intente más tarde. Se conservó la información anterior.']);
            }
            if (! $respuesta->successful() || $respuesta->json('ok') !== true || ! is_array($respuesta->json('data'))) {
                $this->incompleto();
            }
            $data = $respuesta->json('data');
            if (! is_string($data['generatedAt'] ?? null) || strtotime($data['generatedAt']) === false) {
                $this->incompleto();
            }
            $datos[$nombre] = $data;
        }

        return $datos;
    }

    /** @param array<string, mixed> $datos */
    private function mismaFoto(array $datos, string $foto): void
    {
        if ($datos['generatedAt'] !== $foto) {
            throw ValidationException::withMessages(['tesseracore' => 'La API cambió su publicación durante la consulta. Intente de nuevo para obtener una versión consistente; se conservó la información anterior.']);
        }
    }

    private function incompleto(): never
    {
        throw ValidationException::withMessages(['tesseracore' => 'La API devolvió información incompleta o inesperada. No se modificó la política.']);
    }
}
