<?php

namespace App\Filament\Resources\CodigoRadicacionResource\Pages;

use App\Filament\Resources\CodigoRadicacionResource;
use App\Models\Dependencia;
use App\Services\Bancos\IntercambioDependenciasBanco;
use App\Services\Bancos\RadicacionBanco;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListCodigosRadicacion extends ListRecords
{
    protected static string $resource = CodigoRadicacionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Crear dependencia')
                ->authorize(fn (): bool => CodigoRadicacionResource::canCreate())
                ->schema(CodigoRadicacionResource::dependenciaForm()),
            ActionGroup::make([
                Action::make('exportarDependencias')->label('Exportar CSV')->icon(Heroicon::OutlinedArrowDownTray)
                    ->authorize(fn (): bool => CodigoRadicacionResource::canAccess())
                    ->action(function (IntercambioDependenciasBanco $intercambio): StreamedResponse {
                        $csv = $intercambio->exportar(auth()->user());

                        return response()->streamDownload(fn () => print ($csv), 'dependencias-bancos.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
                    }),
                Action::make('importarDependencias')->label('Importar CSV')->icon(Heroicon::OutlinedArrowUpTray)
                    ->authorize(fn (): bool => CodigoRadicacionResource::canAccess())
                    ->modalHeading('Importar dependencias y códigos')
                    ->modalDescription('Crea o actualiza por código institucional. No elimina dependencias ni modifica asignaciones de usuarios. Los códigos de radicación vacíos conservan el valor existente.')
                    ->schema([
                        FileUpload::make('archivo')->label('Archivo CSV UTF-8')->required()->disk('local')
                            ->directory('bank-dependencies-imports')->visibility('private')->maxSize(2048)
                            ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                            ->rules(['extensions:csv']),
                    ])
                    ->action(function (array $data, IntercambioDependenciasBanco $intercambio): void {
                        $archivo = (string) $data['archivo'];
                        abort_unless(str_starts_with($archivo, 'bank-dependencies-imports/') && ! str_contains($archivo, '..'), 422);
                        try {
                            $resultado = $intercambio->importar(auth()->user(), Storage::disk('local')->path($archivo));
                            Notification::make()->title('Importación completada')
                                ->body("Dependencias creadas: {$resultado['creadas']}. Actualizadas: {$resultado['actualizadas']}.")
                                ->success()->send();
                        } catch (ValidationException $exception) {
                            Notification::make()->title('No se importó el archivo')
                                ->body(collect($exception->errors())->flatten()->implode(' '))->danger()->send();
                        } finally {
                            Storage::disk('local')->delete($archivo);
                        }
                    }),
            ])->label('Importar / exportar')->icon(Heroicon::OutlinedArrowsRightLeft)->button(),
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
