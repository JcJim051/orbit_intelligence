<?php

namespace App\Filament\Resources;

use App\Filament\Micrositio\MicrositioResource;
use App\Filament\Resources\MicrositioPoliticaResource\Pages\ListMicrositioPoliticas;
use App\Models\MicrositioPolitica;
use App\Services\Micrositio\HojaMicrositio;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class MicrositioPoliticaResource extends MicrositioResource
{
    protected static ?string $model = MicrositioPolitica::class;

    protected static ?string $navigationLabel = 'Políticas públicas';

    protected static ?string $modelLabel = 'política pública';

    protected static ?string $pluralModelLabel = 'Políticas públicas';

    protected static ?string $slug = 'micrositio-politicas';

    protected static ?int $navigationSort = 55;

    public static function seccion(): string
    {
        return 'politicas';
    }

    public static function accionesDePagina(): array
    {
        $acciones = array_map(function (Action $accion): Action {
            if ($accion->getName() !== 'importar') {
                return $accion;
            }

            return $accion->label('Importar Excel')
                ->modalHeading('Importar políticas públicas')
                ->modalDescription('Crea o actualiza por identificador (slug). Conserva las políticas existentes y sus documentos. Revise la vista previa antes de publicar.')
                ->schema([
                    FileUpload::make('archivo')->label('Archivo Excel (.xlsx)')->required()
                        ->disk('local')->directory('micrositio/importaciones')->maxSize(5120)
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                        ->rules(['extensions:xlsx'])->helperText('Use la plantilla. Máximo 5 MB y 1000 políticas.'),
                ])
                ->action(function (array $data): void {
                    $archivo = (string) $data['archivo'];
                    abort_unless(str_starts_with($archivo, 'micrositio/importaciones/') && ! str_contains($archivo, '..') && ! str_contains($archivo, '\\'), 422);
                    try {
                        $total = app(HojaMicrositio::class)->importar('politicas', Storage::disk('local')->path($archivo));
                        Notification::make()->title($total > 0 ? $total.' políticas importadas al borrador' : 'No hay filas para importar')
                            ->body($total > 0 ? 'Revise la vista previa y publique cuando estén listas.' : 'Complete la plantilla con los datos de sus políticas.')
                            ->success()->send();
                    } catch (ValidationException $exception) {
                        Notification::make()->title('No se importó el archivo')
                            ->body(collect($exception->errors())->flatten()->take(10)->implode(' '))->danger()->send();
                    } finally {
                        Storage::disk('local')->delete($archivo);
                    }
                });
        }, parent::accionesDePagina());

        return $acciones;
    }

    public static function urlVistaPrevia(): string
    {
        return route('micrositio.politicas', ['preview' => 1]);
    }

    public static function columnas(): array
    {
        return [
            TextColumn::make('nombre')->label('Nombre')->searchable(),
            TextColumn::make('vigencia')->label('Vigencia'),
            TextColumn::make('estado_ciclo')->label('Estado')->formatStateUsing(fn (?string $state): string => MicrositioPolitica::ESTADOS_CICLO[$state] ?? 'Adoptada')->badge(),
        ];
    }

    public static function campos(): array
    {
        return [
            TextInput::make('nombre')->label('Nombre')->required()->maxLength(200)->columnSpanFull(),
            TextInput::make('slug')->label('Identificador en la dirección')->required()->maxLength(200)
                ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->unique(ignoreRecord: true)
                ->helperText('Letras minúsculas y guiones. Ejemplo: primera-infancia.'),
            TextInput::make('orden')->label('Orden')->integer()->minValue(0)->default(0)->required(),
            Textarea::make('descripcion')->label('Descripción')->dehydrateStateUsing(fn (?string $state): string => $state ?? '')->maxLength(5000)->rows(3)->columnSpanFull(),
            Textarea::make('objetivo')->label('Objetivo')->maxLength(10000)->rows(4)->columnSpanFull(),
            TextInput::make('ordenanza')->label('Ordenanza')->maxLength(255),
            TextInput::make('vigencia')->label('Vigencia')->maxLength(255),
            Select::make('estado_ciclo')->label('Estado de la política')->options(MicrositioPolitica::ESTADOS_CICLO)->default('adoptada')->required(),
            TextInput::make('responsable')->label('Dependencia líder')->maxLength(255),
            TextInput::make('enlace_responsable')->label('Persona responsable (uso administrativo)')->maxLength(150),
            FileUpload::make('documentos')->label('Documentos de la política')
                ->multiple()->disk('local')->directory('micrositio/politicas')
                ->storeFileNamesIn('nombres_documentos')
                ->acceptedFileTypes(['application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                ->maxSize(10240)->maxFiles(20)->reorderable()
                ->helperText('PDF, Word (.docx) o Excel (.xlsx), hasta 10 MB por archivo. Guarda y publica para mostrarlos en la página.')
                ->columnSpanFull(),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListMicrositioPoliticas::route('/')];
    }
}
