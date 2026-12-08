<?php

namespace App\Filament\Resources;

use App\Filament\Micrositio\MicrositioResource;
use App\Filament\Resources\MicrositioMinibannerResource\Pages\ListMicrositioMinibanners;
use App\Models\MicrositioMinibanner;
use BackedEnum;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class MicrositioMinibannerResource extends MicrositioResource
{
    /** @var array<string, string> */
    public const COLORES = [
        'verde' => '#008C3A',
        'azul' => '#1F5FA8',
        'ocre' => '#8A5E12',
        'vino' => '#8E2C48',
        'petroleo' => '#1B6F77',
        'pizarra' => '#212F3C',
    ];

    protected static ?string $model = MicrositioMinibanner::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static ?string $navigationLabel = 'Mini banners';

    protected static ?string $modelLabel = 'mini banner';

    protected static ?string $pluralModelLabel = 'Mini banners';

    protected static ?string $slug = 'micrositio-minibanners';

    protected static ?int $navigationSort = 32;

    public static function seccion(): string
    {
        return 'minibanners';
    }

    public static function tieneExcel(): bool
    {
        return false;
    }

    public static function antesDePublicar(): void
    {
        $activos = MicrositioMinibanner::query()->where('activo', true)->count();

        if ($activos !== 0 && ! in_array($activos, [2, 4, 6, 8], true)) {
            throw ValidationException::withMessages([
                'activo' => 'Los mini banners activos deben ser 2, 4, 6 u 8. Con cero activos la franja no se muestra. Ahora hay '.$activos.'.',
            ]);
        }
    }

    public static function columnas(): array
    {
        return [
            TextColumn::make('titulo')->label('Título')->searchable(),
            TextColumn::make('url')->label('Enlace')->limit(48),
            TextColumn::make('orden')->label('Orden'),
            IconColumn::make('activo')->label('Activo')->boolean(),
        ];
    }

    public static function campos(): array
    {
        return [
            TextInput::make('titulo')->label('Título')->required()->maxLength(120)->columnSpanFull(),
            TextInput::make('url')
                ->label('Enlace')
                ->required()
                ->maxLength(500)
                ->rules(['regex:/^(https?:\/\/|\/)/'])
                ->helperText('Ruta interna del micrositio, por ejemplo /micrositio/indicadores, o una URL http(s).')
                ->columnSpanFull(),
            Toggle::make('nueva_pestana')->label('Abrir en una pestaña nueva')->default(false),
            FileUpload::make('imagen_path')
                ->label('Imagen de fondo')
                ->disk('public')
                ->directory('micrositio/minibanners')
                ->acceptedFileTypes(['image/jpeg', 'image/webp'])
                ->maxSize(300)
                ->helperText('Foto real del Meta, a color, sin texto ni logos. Horizontal 3:1 (1200×400 px, mínimo 900×300). Deje despejada la zona inferior izquierda: ahí van el ícono y el título. Prefiera luz de día y evite fotos muy oscuras o saturadas de detalles. JPG o WEBP, peso máximo 300 KB. Use solo imágenes con derechos de uso y crédito. Si no carga imagen, el banner se muestra con el fondo verde institucional.')
                ->columnSpanFull(),
            TextInput::make('credito')->label('Crédito de la foto')->maxLength(180)->helperText('Opcional. Se muestra en pequeño sobre el banner.')->columnSpanFull(),
            Select::make('icono')
                ->label('Ícono de la lista')
                ->options([
                    'plan' => 'Plan',
                    'indicadores' => 'Indicadores',
                    'publicaciones' => 'Publicaciones',
                    'politicas' => 'Políticas públicas',
                ])
                ->native(false)
                ->placeholder('Sin ícono de la lista'),
            FileUpload::make('icono_path')
                ->label('Ícono propio')
                ->disk('public')
                ->directory('micrositio/minibanners/iconos')
                ->acceptedFileTypes(['image/svg+xml', 'image/png'])
                ->maxSize(100)
                ->helperText('SVG o PNG con fondo transparente, en blanco o de un solo color. Tamaño sugerido 64×64 px. Peso máximo 100 KB. Si sube un archivo, reemplaza el ícono de la lista.')
                ->columnSpanFull(),
            Select::make('color_modo')
                ->label('Color del círculo')
                ->options([
                    'verde' => 'Verde',
                    'azul' => 'Azul',
                    'ocre' => 'Ocre oscuro',
                    'vino' => 'Vino',
                    'petroleo' => 'Petróleo',
                    'pizarra' => 'Pizarra',
                    'personalizado' => 'Personalizado',
                ])
                ->default('verde')
                ->native(false)
                ->live()
                ->required()
                ->afterStateUpdated(function (?string $state, Set $set): void {
                    if (is_string($state) && isset(self::COLORES[$state])) {
                        $set('color_circulo', self::COLORES[$state]);
                    }
                }),
            ColorPicker::make('color_circulo')
                ->label('Color personalizado')
                ->default('#008C3A')
                ->hex()
                ->live()
                ->visible(fn (Get $get): bool => $get('color_modo') === 'personalizado')
                ->dehydratedWhenHidden()
                ->dehydrateStateUsing(function (?string $state, Get $get): string {
                    $modo = (string) $get('color_modo');

                    if (isset(self::COLORES[$modo])) {
                        return self::COLORES[$modo];
                    }

                    return self::hex((string) $state);
                })
                ->rules(['regex:/^#[0-9A-Fa-f]{6}$/'])
                ->helperText(function (Get $get): ?string {
                    if ($get('color_modo') !== 'personalizado' || self::contrasteConBlanco((string) $get('color_circulo')) >= 3) {
                        return null;
                    }

                    return 'Este color es muy claro: el ícono blanco puede no leerse. Elige un tono más oscuro.';
                }),
            Placeholder::make('vista_color')
                ->label('Vista previa')
                ->content(function (Get $get): HtmlString {
                    $hex = self::hex((string) ($get('color_circulo') ?: '#008C3A'));

                    return new HtmlString('<span aria-hidden="true" style="display:inline-grid;place-items:center;width:48px;height:48px;border-radius:50%;background:'.e($hex).';border:2px solid #fff;box-shadow:0 0 0 1px #d0d5dd"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.8"><circle cx="12" cy="12" r="3"/></svg></span>');
                }),
            TextInput::make('orden')->label('Orden')->numeric()->default(0)->minValue(0),
            Toggle::make('activo')->label('Activo')->default(true)->helperText('La franja pública solo aparece con 2, 4, 6 u 8 banners activos.'),
        ];
    }

    public static function hex(string $color): string
    {
        $hex = strtoupper(trim($color));

        return preg_match('/^#[0-9A-F]{6}$/', $hex) === 1 ? $hex : '#008C3A';
    }

    public static function contrasteConBlanco(string $color): float
    {
        $hex = ltrim(self::hex($color), '#');
        $canales = array_map(function (string $par): float {
            $valor = hexdec($par) / 255;

            return $valor <= 0.03928 ? $valor / 12.92 : (($valor + 0.055) / 1.055) ** 2.4;
        }, [substr($hex, 0, 2), substr($hex, 2, 2), substr($hex, 4, 2)]);
        $luminancia = (0.2126 * $canales[0]) + (0.7152 * $canales[1]) + (0.0722 * $canales[2]);

        return (1 + 0.05) / ($luminancia + 0.05);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMicrositioMinibanners::route('/'),
        ];
    }
}
