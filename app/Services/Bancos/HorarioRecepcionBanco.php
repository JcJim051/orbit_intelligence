<?php

namespace App\Services\Bancos;

use App\Models\BankReceivingSetting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class HorarioRecepcionBanco
{
    public const ZONA_HORARIA = 'America/Bogota';

    public function obtener(): ?BankReceivingSetting
    {
        return Schema::hasTable('bank_receiving_settings')
            ? BankReceivingSetting::query()->with('updatedBy')->find(1)
            : null;
    }

    /** @return array{restriccion: bool, abierta: bool, apertura: string, cierre: string, descripcion: string, dias: array<int, int>, proxima_apertura: ?string, mensaje: string} */
    public function estado(): array
    {
        $setting = $this->obtener();
        $restriccion = $setting?->restriction_enabled ?? true;
        $apertura = $setting?->opens_at ?? '08:00';
        $cierre = $setting?->closes_at ?? '15:00';
        $dias = $this->diasRecepcion($setting);
        $ahora = Carbon::now(self::ZONA_HORARIA);
        $abierta = ! $restriccion || (in_array($ahora->isoWeekday(), $dias, true) && $ahora->format('H:i') >= $apertura && $ahora->format('H:i') < $cierre);
        $descripcion = $this->descripcionHorario($apertura, $cierre, $dias);
        $proxima = null;
        if (! $abierta) {
            $fecha = $ahora->copy()->startOfDay()->setTimeFromTimeString($apertura);
            if (! in_array($ahora->isoWeekday(), $dias, true) || $ahora->greaterThanOrEqualTo($fecha)) {
                do {
                    $fecha->addDay();
                } while (! in_array($fecha->isoWeekday(), $dias, true));
            }
            $proxima = $fecha->locale('es')->translatedFormat('l j \d\e F').' a las '.$this->horaLegible($apertura);
        }

        return [
            'restriccion' => $restriccion, 'abierta' => $abierta,
            'apertura' => $apertura, 'cierre' => $cierre, 'descripcion' => $descripcion, 'dias' => $dias,
            'proxima_apertura' => $proxima,
            'mensaje' => $abierta ? '' : 'Fuera del horario de recepción. '.$descripcion.' Podrá enviar su solicitud el '.$proxima.'.',
        ];
    }

    public function exigirAbierto(): void
    {
        $estado = $this->estado();
        if (! $estado['abierta']) {
            throw ValidationException::withMessages(['horario' => $estado['mensaje']])->redirectTo(route('banks.create'));
        }
    }

    public function fechaRadicacion(?Carbon $momento = null): Carbon
    {
        $ahora = ($momento ?? Carbon::now(self::ZONA_HORARIA))->copy()->timezone(self::ZONA_HORARIA);
        $fecha = $ahora->copy()->startOfDay();
        $cierre = $this->obtener()?->closes_at ?? '15:00';
        if ($ahora->format('H:i') >= $cierre) {
            $fecha->addDay();
        }
        if ($fecha->isSunday()) {
            $fecha->addDay();
        }

        return $fecha;
    }

    public function guardarHorario(string $apertura, string $cierre, User $actor, ?array $dias = null): void
    {
        $this->autorizar($actor);
        $dias ??= $this->diasRecepcion($this->obtener());
        Validator::make(['apertura' => $apertura, 'cierre' => $cierre, 'dias' => $dias], [
            'dias' => ['required', 'array', 'min:1', 'max:7'],
            'dias.*' => ['required', 'integer', 'between:1,7', 'distinct'],
            'apertura' => ['required', 'date_format:H:i'],
            'cierre' => ['required', 'date_format:H:i', 'after:apertura'],
        ], [
            'dias.required' => 'Seleccione al menos un día.',
            'dias.min' => 'Seleccione al menos un día.',
            'dias.*.between' => 'Seleccione días válidos.',
            'apertura.required' => 'Indique la hora de apertura.',
            'cierre.required' => 'Indique la hora de cierre.',
            'apertura.date_format' => 'Ingrese una hora de apertura válida.',
            'cierre.date_format' => 'Ingrese una hora de cierre válida.',
            'cierre.after' => 'El cierre debe ser posterior a la apertura.',
        ])->validate();
        BankReceivingSetting::query()->updateOrCreate(['id' => 1], [
            'opens_at' => $apertura, 'closes_at' => $cierre, 'receiving_days' => array_map('intval', array_values($dias)), 'updated_by' => $actor->id,
        ]);
    }

    public function cambiarRestriccion(bool $activa, User $actor): void
    {
        $this->autorizar($actor);
        BankReceivingSetting::query()->updateOrCreate(['id' => 1], [
            'restriction_enabled' => $activa, 'updated_by' => $actor->id,
        ]);
    }

    /** @return array<int, int> */
    private function diasRecepcion(?BankReceivingSetting $setting): array
    {
        $dias = array_values(array_unique(array_filter(array_map('intval', (array) ($setting?->receiving_days ?? [1, 2, 3, 4, 5])), fn (int $dia): bool => $dia >= 1 && $dia <= 7)));
        sort($dias);

        return $dias ?: [1, 2, 3, 4, 5];
    }

    /** @param array<int, int|string> $dias */
    public function descripcionHorario(string $apertura, string $cierre, array $dias): string
    {
        $dias = array_values(array_intersect([1, 2, 3, 4, 5, 6, 7], array_map('intval', $dias)));

        return $this->descripcionDias($dias).', de '.$this->horaLegible($apertura).' a '.$this->horaLegible($cierre).'.';
    }

    /** @param array<int, int> $dias */
    private function descripcionDias(array $dias): string
    {
        return match ($dias) {
            [] => 'Sin días seleccionados',
            [1, 2, 3, 4, 5] => 'Lunes a viernes',
            [1, 2, 3, 4, 5, 6] => 'Lunes a sábado',
            [1, 2, 3, 4, 5, 6, 7] => 'Todos los días',
            default => implode(', ', array_map(fn (int $dia): string => [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'][$dia], $dias)),
        };
    }

    private function autorizar(User $actor): void
    {
        abort_unless($actor->active && $actor->isAdmin(), 403);
    }

    public function horaLegible(string $hora): string
    {
        if (! preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $hora)) {
            return '—';
        }

        return str_replace(['am', 'pm'], ['a. m.', 'p. m.'], Carbon::createFromFormat('H:i', $hora, self::ZONA_HORARIA)->format('g:i a'));
    }
}
