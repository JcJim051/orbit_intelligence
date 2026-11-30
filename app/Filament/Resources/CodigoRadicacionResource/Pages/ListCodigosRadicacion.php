<?php

namespace App\Filament\Resources\CodigoRadicacionResource\Pages;

use App\Filament\Resources\CodigoRadicacionResource;
use App\Models\Dependencia;
use App\Services\Bancos\RadicacionBanco;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Validation\Rule;

class ListCodigosRadicacion extends ListRecords
{
    protected static string $resource = CodigoRadicacionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Crear dependencia')
                ->authorize(fn (): bool => CodigoRadicacionResource::canCreate())
                ->schema(CodigoRadicacionResource::dependenciaForm()),
            Action::make('registrarCodigo')
                ->label('Registrar código')
                ->modalHeading('Registrar código de radicación')
                ->modalDescription('Seleccione una dependencia existente y asigne su código. Si ya tiene uno, será reemplazado.')
                ->modalSubmitActionLabel('Guardar código')
                ->authorize(fn (): bool => auth()->user()?->puedeAsignarCodigoRadicacion() ?? false)
                ->schema([
                    Select::make('dependencia_id')
                        ->label('Dependencia')
                        ->options(fn (): array => Dependencia::query()->where('activo', true)->orderBy('nombre')->pluck('nombre', 'id')->all())
                        ->searchable()
                        ->required()
                        ->rules([Rule::exists('dependencias', 'id')->where('activo', true)->whereNull('deleted_at')]),
                    TextInput::make('codigo_radicacion')
                        ->label('Código de radicación')
                        ->helperText('Entre 4 y 20 caracteres: letras, números o guiones. Debe ser único por dependencia.')
                        ->required()
                        ->minLength(4)
                        ->maxLength(20)
                        ->regex('/^[A-Za-z0-9-]{4,20}$/'),
                ])
                ->action(function (array $data): void {
                    abort_unless(auth()->user()?->puedeAsignarCodigoRadicacion(), 403);
                    $dependencia = Dependencia::query()->where('activo', true)->findOrFail($data['dependencia_id']);
                    app(RadicacionBanco::class)->guardarCodigo($dependencia, $data['codigo_radicacion']);
                    Notification::make()->title('Código de radicación guardado')->success()->send();
                }),
        ];
    }
}
