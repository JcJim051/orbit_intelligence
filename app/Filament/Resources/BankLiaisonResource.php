<?php

namespace App\Filament\Resources;

use App\Enums\UserRole;
use App\Filament\Resources\BankLiaisonResource\Pages\ListBankLiaisons;
use App\Models\Dependencia;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use UnitEnum;

class BankLiaisonResource extends Resource
{
    protected static ?string $model = User::class;

    protected static UserRole $liaisonRole = UserRole::BankReviewer;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Bancos de proyectos';

    protected static ?string $navigationLabel = 'Enlaces de formulación';

    protected static ?string $modelLabel = 'enlace de formulación';

    protected static ?string $pluralModelLabel = 'Enlaces de formulación';

    protected static ?string $slug = 'enlaces-banco';

    protected static ?int $navigationSort = 30;

    public static function canAccess(): bool
    {
        return auth()->user()?->puedeAdministrarEnlacesBanco() ?? false;
    }

    public static function canCreate(): bool
    {
        return static::canAccess();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canAccess() && $record instanceof User && $record->role === static::$liaisonRole;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('role', static::$liaisonRole)->with('dependencias');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nombre')->searchable()->sortable(),
                TextColumn::make('email')->label('Correo')->searchable(),
                TextColumn::make('dependencias.nombre')->label('Dependencia')->listWithLineBreaks()->placeholder('Sin asignar'),
                IconColumn::make('active')->label('Activo')->boolean(),
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Editar enlace')->iconButton()->tooltip('Editar enlace')
                    ->authorize(fn (User $record): bool => static::canEdit($record))
                    ->fillForm(fn (User $record): array => [
                        'name' => $record->name,
                        'email' => $record->email,
                        'active' => $record->active,
                        'dependencia_ids' => $record->dependencias->pluck('id')->all(),
                    ])
                    ->schema(static::enlaceForm(false))
                    ->using(fn (User $record, array $data): User => static::guardarEnlace($data, $record)),
            ])
            ->defaultSort('name');
    }

    public static function enlaceForm(bool $creating): array
    {
        return [
            TextInput::make('name')->label('Nombre completo')->required()->maxLength(120),
            TextInput::make('email')->label('Correo electrónico')->email()->required()->maxLength(180)
                ->unique(table: User::class, column: 'email', ignoreRecord: true),
            Select::make('dependencia_ids')->label('Dependencias asignadas')
                ->options(fn (): array => Dependencia::query()->where('activo', true)->orderBy('nombre')->pluck('nombre', 'id')->all())
                ->multiple()->searchable()->preload()->required()
                ->rules(['array', Rule::exists('dependencias', 'id')->where('activo', true)->whereNull('deleted_at')])
                ->helperText(static::$liaisonRole === UserRole::BankFollowup
                    ? 'Seleccione una o más dependencias. El enlace solo podrá consultar sus solicitudes, sin cambiar estados ni eliminarlas.'
                    : 'Seleccione una o más dependencias. El enlace solo verá y revisará sus solicitudes y no podrá eliminarlas.'),
            Toggle::make('active')->label('Cuenta activa')->default(true),
            TextInput::make('password')->label($creating ? 'Contraseña inicial' : 'Nueva contraseña')
                ->password()->revealable()->required($creating)->minLength(12)->confirmed()
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->helperText($creating ? 'Mínimo 12 caracteres.' : 'Déjela vacía para conservar la contraseña actual.'),
            TextInput::make('password_confirmation')->label('Confirmar contraseña')->password()->revealable()
                ->required(fn (Get $get): bool => filled($get('password')))->dehydrated(false),
        ];
    }

    public static function guardarEnlace(array $data, ?User $record = null): User
    {
        abort_unless(auth()->user()?->puedeAdministrarEnlacesBanco(), 403);

        return DB::transaction(function () use ($data, $record): User {
            $dependenciaIds = Dependencia::query()->where('activo', true)->whereIn('id', $data['dependencia_ids'])->pluck('id')->all();
            abort_unless($dependenciaIds !== [] && count($dependenciaIds) === count(array_unique($data['dependencia_ids'])), 422);
            $enlace = $record instanceof User
                ? User::query()->where('role', static::$liaisonRole)->lockForUpdate()->findOrFail($record->id)
                : new User;
            $enlace->fill([
                'name' => $data['name'],
                'email' => $data['email'],
                'active' => (bool) ($data['active'] ?? true),
                'role' => static::$liaisonRole,
            ]);
            if (filled($data['password'] ?? null)) {
                $enlace->password = $data['password'];
            }
            $enlace->save();
            $enlace->dependencias()->sync($dependenciaIds);
            if (! $enlace->active || ($record instanceof User && filled($data['password'] ?? null))) {
                $enlace->tokens()->delete();
            }

            return $enlace;
        });
    }

    public static function getPages(): array
    {
        return ['index' => ListBankLiaisons::route('/')];
    }
}
