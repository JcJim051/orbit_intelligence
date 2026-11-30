<?php

namespace App\Filament\Resources;

use App\Enums\TipoDependencia;
use App\Filament\Resources\CodigoRadicacionResource\Pages\ListCodigosRadicacion;
use App\Models\Dependencia;
use App\Services\Bancos\RadicacionBanco;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CodigoRadicacionResource extends Resource
{
    protected static ?string $model = Dependencia::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup = 'Bancos de proyectos';

    protected static ?string $navigationLabel = 'Dependencias y códigos';

    protected static ?string $modelLabel = 'dependencia';

    protected static ?string $pluralModelLabel = 'Dependencias y códigos';

    protected static ?string $slug = 'codigos-radicacion';

    protected static ?int $navigationSort = 20;

    public static function canAccess(): bool
    {
        return auth()->user()?->puedeAsignarCodigoRadicacion() ?? false;
    }

    public static function canCreate(): bool
    {
        return static::canAccess();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canAccess() && $record instanceof Dependencia;
    }

    public static function canDelete(Model $record): bool
    {
        return static::canAccess() && $record instanceof Dependencia;
    }

    public static function dependenciaForm(): array
    {
        return [
            TextInput::make('codigo')->label('Código institucional')->required()->maxLength(50)
                ->unique(table: Dependencia::class, column: 'codigo', ignoreRecord: true)
                ->helperText('Identificador de la dependencia, por ejemplo SEC. EDUCACION. El código de radicación se asigna por separado.'),
            TextInput::make('nombre')->label('Nombre de la dependencia')->required()->maxLength(255),
            TextInput::make('sigla')->label('Sigla')->maxLength(120),
            Select::make('tipo')->label('Tipo')->options(TipoDependencia::options())->required()
                ->default(TipoDependencia::PorConfirmar->value),
            Toggle::make('activo')->label('Dependencia activa')->default(true),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->orderBy('nombre');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('codigo')->label('Código institucional')->searchable(),
                TextColumn::make('nombre')->label('Dependencia')->searchable(),
                TextColumn::make('codigo_radicacion')->label('Código de radicación')->placeholder('Sin código')->searchable(),
                TextColumn::make('activo')->label('Activa')->badge()->formatStateUsing(fn (bool $state): string => $state ? 'Sí' : 'No'),
            ])
            ->recordActions([
                EditAction::make()->label('Editar dependencia')->iconButton()->tooltip('Editar dependencia')->schema(static::dependenciaForm())
                    ->authorize(fn (Dependencia $record): bool => static::canEdit($record)),
                DeleteAction::make()->label('Eliminar dependencia')->iconButton()->tooltip('Eliminar dependencia')
                    ->authorize(fn (Dependencia $record): bool => static::canDelete($record))
                    ->modalDescription('La dependencia dejará de estar disponible para nuevas solicitudes. Las solicitudes anteriores se conservarán.'),
                Action::make('asignar')
                    ->label('Asignar código')->icon(Heroicon::OutlinedKey)->iconButton()->tooltip('Asignar código')
                    ->authorize(fn (): bool => auth()->user()?->puedeAsignarCodigoRadicacion() ?? false)
                    ->fillForm(fn (Dependencia $record): array => [
                        'codigo_radicacion' => $record->codigo_radicacion,
                    ])
                    ->schema([
                        TextInput::make('codigo_radicacion')
                            ->label('Código que escribirá la secretaría')
                            ->maxLength(20)
                            ->helperText('Entre 4 y 20 caracteres: letras, números o guiones. Déjelo vacío para retirarlo.'),
                    ])
                    ->action(function (Dependencia $record, array $data): void {
                        app(RadicacionBanco::class)->guardarCodigo($record, $data['codigo_radicacion'] ?? null);
                        Notification::make()->title('Código de radicación guardado')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCodigosRadicacion::route('/'),
        ];
    }
}
