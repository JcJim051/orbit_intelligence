<?php

namespace App\Livewire\Bancos;

use App\Models\User;
use App\Services\Bancos\HorarioRecepcionBanco;
use Filament\Notifications\Notification;
use Illuminate\View\View;
use Livewire\Component;

class HorarioRecepcion extends Component
{
    public bool $restriccionActiva = true;

    public string $apertura = '08:00';

    public string $cierre = '15:00';

    /** @var array<int, int|string> */
    public array $dias = [1, 2, 3, 4, 5];

    public function mount(HorarioRecepcionBanco $horario): void
    {
        $this->actor();
        $estado = $horario->estado();
        $this->restriccionActiva = $estado['restriccion'];
        $this->apertura = $estado['apertura'];
        $this->cierre = $estado['cierre'];
        $this->dias = $estado['dias'];
    }

    public function updatedRestriccionActiva(): void
    {
        app(HorarioRecepcionBanco::class)->cambiarRestriccion($this->restriccionActiva, $this->actor());
        Notification::make()->title($this->restriccionActiva ? 'Bloqueo por horario activado' : 'Recepción habilitada sin bloqueo de horario')->success()->send();
    }

    public function save(HorarioRecepcionBanco $horario): void
    {
        $horario->guardarHorario($this->apertura, $this->cierre, $this->actor(), $this->dias);
        $this->resetValidation();
        Notification::make()->title('Horario de recepción actualizado')->success()->send();
    }

    private function actor(): User
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User && $actor->active && $actor->isAdmin(), 403);

        return $actor;
    }

    public function render(): View
    {
        $this->actor();

        $horario = app(HorarioRecepcionBanco::class);

        return view('livewire.bancos.horario-recepcion', [
            'estado' => $horario->estado(),
            'descripcionHorario' => $horario->descripcionHorario($this->apertura, $this->cierre, $this->dias),
            'cierreLegible' => $horario->horaLegible($this->cierre),
        ]);
    }
}
