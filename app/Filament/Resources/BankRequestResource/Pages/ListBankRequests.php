<?php

namespace App\Filament\Resources\BankRequestResource\Pages;

use App\Enums\BankRequestStatus;
use App\Filament\Resources\BankLiaisonResource;
use App\Filament\Resources\BankRequestResource;
use App\Models\Dependencia;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

class ListBankRequests extends ListRecords
{
    protected static string $resource = BankRequestResource::class;

    #[Url(as: 'dependencia')]
    public string $dependenciaSeleccionada = '';

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        $tabs = ['todas' => Tab::make('Todas')];
        foreach (config('bank_requests.certificate_options') as $tipo => $nombre) {
            $tabs[$tipo] = Tab::make($nombre)->modifyQueryUsing(
                fn (Builder $query): Builder => $query->where('procedure_type', 'bank_certificate')->where('contract_type', $tipo),
            );
        }
        foreach (config('bank_requests.budget_modes') as $modo => $nombre) {
            $tabs[$modo] = Tab::make($nombre)->modifyQueryUsing(
                fn (Builder $query): Builder => $query->where('procedure_type', 'project_registration')->where('budget_mode', $modo),
            );
        }
        $tabs['otros'] = Tab::make('Otros trámites')->modifyQueryUsing(
            fn (Builder $query): Builder => $query->where(fn (Builder $tramites): Builder => $tramites
                ->whereNull('procedure_type')->orWhere('procedure_type', '!=', 'bank_certificate')),
        );

        return $tabs;
    }

    public function content(Schema $schema): Schema
    {
        if ($this->dependenciaSeleccionada !== '') {
            return parent::content($schema);
        }

        $solicitudes = $this->applySearchToTableQuery(BankRequestResource::getEloquentQuery());
        $dependencias = $this->dependenciasVisibles();
        if (filled($this->getTableSearch())) {
            $dependencias->whereIn('id', (clone $solicitudes)->select('dependencia_id'));
        }
        $conteo = (clone $solicitudes)->toBase()
            ->selectRaw('dependencia_id, count(*) as total')
            ->groupBy('dependencia_id')
            ->pluck('total', 'dependencia_id');
        $tarjetas = $dependencias->orderBy('nombre')->get()
            ->map(fn (Dependencia $dependencia): array => [
                'nombre' => $dependencia->nombre,
                'total' => (int) ($conteo[$dependencia->getKey()] ?? 0),
                'url' => BankRequestResource::getUrl(parameters: ['dependencia' => $dependencia->getKey(), 'search' => $this->getTableSearch()]),
            ]);

        if (auth()->user()?->veTodosLosBancos()) {
            $sinDependencia = $this->sinDependenciaActiva(clone $solicitudes)->count();
            if ($sinDependencia > 0) {
                $tarjetas->push([
                    'nombre' => 'Sin dependencia activa',
                    'total' => $sinDependencia,
                    'url' => BankRequestResource::getUrl(parameters: ['dependencia' => 'sin-dependencia', 'search' => $this->getTableSearch()]),
                ]);
            }
        }

        return $schema->components([View::make('filament.bancos.dependencias')->viewData(['tarjetas' => $tarjetas])]);
    }

    public function getTitle(): string
    {
        return match ($this->dependenciaSeleccionada) {
            '' => 'Solicitudes de banco',
            'firma' => 'Pendientes de firma y radicación',
            'revision' => 'Anulaciones y correcciones',
            'sin-dependencia' => 'Sin dependencia activa',
            default => $this->dependenciaActual->nombre,
        };
    }

    #[Computed]
    public function dependenciaActual(): Dependencia
    {
        abort_unless(ctype_digit($this->dependenciaSeleccionada), 404);

        return $this->dependenciasVisibles()->whereKey($this->dependenciaSeleccionada)->firstOrFail();
    }

    protected function getTableQuery(): Builder
    {
        $query = BankRequestResource::getEloquentQuery();

        return match ($this->dependenciaSeleccionada) {
            '' => $query->whereRaw('1 = 0'),
            'firma' => $this->pendientesFirma($query),
            'revision' => $this->pendientesRevision($query),
            'sin-dependencia' => $this->sinDependenciaActiva($query),
            default => $query->where('dependencia_id', $this->dependenciaActual->getKey()),
        };
    }

    protected function authorizeAccess(): void
    {
        abort_unless(BankRequestResource::canAccess(), 403);
    }

    private function pendientesFirma(Builder $query): Builder
    {
        abort_unless(auth()->user()?->isInvestmentManager(), 404);

        return $query->whereIn('status', [BankRequestStatus::EnFirma, BankRequestStatus::Firmado]);
    }

    private function pendientesRevision(Builder $query): Builder
    {
        abort_unless(auth()->user()?->isBankReviewer(), 404);

        return $query->whereIn('status', [
            BankRequestStatus::AnulacionSolicitada,
            BankRequestStatus::CorreccionSolicitada,
            BankRequestStatus::EnCorreccion,
        ]);
    }

    private function sinDependenciaActiva(Builder $query): Builder
    {
        abort_unless(auth()->user()?->veTodosLosBancos(), 404);

        return $query->whereDoesntHave('dependencia', fn (Builder $dependencias): Builder => $dependencias->where('activo', true)->withoutTrashed());
    }

    /** @return Builder<Dependencia> */
    private function dependenciasVisibles(): Builder
    {
        $user = auth()->user();
        $query = Dependencia::query()->where('activo', true);

        if ($user instanceof User && ! $user->veTodosLosBancos()) {
            $query->whereKey($user->dependenciaIdsAsignadas());
        }

        return $query;
    }

    public function refrescarSolicitudes(): void
    {
        $this->authorizeAccess();

        if ($this->getMountedAction()) {
            $this->skipRender();

            return;
        }

        $this->flushCachedTableRecords();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('dependencias')->label('Volver a dependencias')->icon(Heroicon::OutlinedArrowLeft)
                ->url(BankRequestResource::getUrl())
                ->visible(fn (): bool => $this->dependenciaSeleccionada !== ''),
            Action::make('enlaces')->label('Enlaces de formulación')->icon(Heroicon::OutlinedUsers)
                ->url(BankLiaisonResource::getUrl())
                ->visible(fn (): bool => $this->dependenciaSeleccionada === '' && BankLiaisonResource::canAccess()),
            Action::make('pendientesFirma')
                ->label(fn (): string => 'Pendientes de firma y radicación ('.$this->pendientesFirma(BankRequestResource::getEloquentQuery())->count().')')
                ->url(BankRequestResource::getUrl(parameters: ['dependencia' => 'firma']))
                ->visible(fn (): bool => $this->dependenciaSeleccionada === '' && (auth()->user()?->isInvestmentManager() ?? false)),
            Action::make('pendientesRevision')
                ->label(fn (): string => 'Anulaciones y correcciones ('.$this->pendientesRevision(BankRequestResource::getEloquentQuery())->count().')')
                ->url(BankRequestResource::getUrl(parameters: ['dependencia' => 'revision']))
                ->visible(fn (): bool => $this->dependenciaSeleccionada === '' && (auth()->user()?->isBankReviewer() ?? false)),
            Action::make('actualizar')->label('Actualizar')->icon(Heroicon::OutlinedArrowPath)
                ->authorize(fn (): bool => auth()->user()?->puedeConsultarBancos() ?? false)
                ->action(function (): void {
                    $this->flushCachedTableRecords();
                }),
        ];
    }
}
