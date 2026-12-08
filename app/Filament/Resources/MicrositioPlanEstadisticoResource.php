<?php

namespace App\Filament\Resources;

use App\Filament\Micrositio\MicrositioResource;
use App\Filament\Resources\MicrositioPlanEstadisticoResource\Pages\EditMicrositioPlanEstadistico;
use App\Filament\Resources\MicrositioPlanEstadisticoResource\Pages\ListMicrositioPlanEstadisticos;
use App\Models\MicrositioPlanEstadistico;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MicrositioPlanEstadisticoResource extends MicrositioResource
{
    protected static ?string $model = MicrositioPlanEstadistico::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static ?string $navigationLabel = 'Plan Estadístico';

    protected static ?string $modelLabel = 'página del Plan Estadístico';

    protected static ?string $pluralModelLabel = 'Plan Estadístico';

    protected static ?string $slug = 'micrositio-plan-estadistico';

    protected static ?int $navigationSort = 58;

    public static function seccion(): string
    {
        return 'plan_estadistico';
    }

    public static function tieneExcel(): bool
    {
        return false;
    }

    public static function puedeCrear(): bool
    {
        return MicrositioPlanEstadistico::query()->doesntExist();
    }

    public static function columnaOrden(): string
    {
        return 'id';
    }

    public static function urlVistaPrevia(): string
    {
        return route('micrositio.plan-estadistico', ['preview' => 1]);
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->recordActions([
            EditAction::make()->label('Editar'),
        ]);
    }

    public static function columnas(): array
    {
        return [
            TextColumn::make('hero_titulo')->label('Título')->searchable()->limit(60),
            TextColumn::make('documento_titulo')->label('Documento destacado')->limit(60),
        ];
    }

    public static function campos(): array
    {
        return [
            Placeholder::make('nota')
                ->label('Cómo se publica')
                ->dehydrated(false)
                ->content('Guarde el borrador y pulse Publicar para mostrarlo en el sitio. Los campos vacíos se ven como [PENDIENTE] mientras ese interruptor esté activo.')
                ->columnSpanFull(),
            Tabs::make('Contenido')->tabs([
                Tab::make('Hero')->schema(static::camposHero()),
                Tab::make('Documento destacado')->schema(static::camposDocumento()),
                Tab::make('Accesos')->schema(static::camposAccesos()),
                Tab::make('Fases')->schema(static::camposFases()),
                Tab::make('Diagnóstico')->schema(static::camposDiagnostico()),
                Tab::make('Marco jurídico')->schema(static::camposNormas()),
                Tab::make('Inventario')->schema(static::camposInventario()),
                Tab::make('Gobernanza')->schema(static::camposGobernanza()),
                Tab::make('ICET')->schema(static::camposIcet()),
                Tab::make('Glosario')->schema(static::camposGlosario()),
                Tab::make('Visibilidad')->schema(static::camposVisibilidad()),
            ])->columnSpanFull(),
        ];
    }

    /**
     * @return list<mixed>
     */
    private static function camposHero(): array
    {
        return [
            TextInput::make('hero_titulo')->label('Título')->required()->maxLength(180)->columnSpanFull(),
            Textarea::make('hero_definicion')->label('Definición breve')->rows(3)->columnSpanFull(),
            TextInput::make('hero_boton')->label('Texto del botón')->maxLength(80),
            TextInput::make('hero_boton_ancla')->label('Ancla del botón')->maxLength(80)
                ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                ->helperText('Ejemplo: documento-destacado.'),
            FileUpload::make('hero_imagen_path')
                ->label('Imagen de fondo')
                ->disk('public')
                ->directory('micrositio/plan-estadistico')
                ->image()
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                ->maxSize(5120)
                ->columnSpanFull(),
            TextInput::make('hero_imagen_alt')->label('Texto alternativo de la foto')->maxLength(180)->columnSpanFull(),
            TextInput::make('hero_credito')->label('Crédito de la foto')->maxLength(255)->columnSpanFull()
                ->helperText('Se muestra pequeño, abajo a la derecha del hero.'),
        ];
    }

    /**
     * @return list<mixed>
     */
    private static function camposDocumento(): array
    {
        return [
            TextInput::make('documento_etiqueta')->label('Rótulo')->maxLength(120),
            TextInput::make('documento_titulo')->label('Título')->required()->maxLength(255)->columnSpanFull(),
            TextInput::make('documento_aprobacion')->label('Línea de aprobación')->maxLength(180)->columnSpanFull(),
            DatePicker::make('documento_fecha')->label('Fecha')->native(false)->displayFormat('d/m/Y'),
            TextInput::make('documento_enlace')->label('Enlace externo')->url()->nullable()->maxLength(500)->columnSpanFull(),
            FileUpload::make('documento_archivo_path')
                ->label('Archivo')
                ->disk('local')
                ->directory('micrositio/plan-estadistico/documentos')
                ->visibility('private')
                ->acceptedFileTypes(['application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                ->maxSize(10240)
                ->storeFileNamesIn('documento_nombre_archivo')
                ->helperText('Si la fecha y el archivo o enlace están vacíos, los botones Ver y Descargar quedan inactivos.')
                ->columnSpanFull(),
        ];
    }

    /**
     * @return list<mixed>
     */
    private static function camposAccesos(): array
    {
        return [
            Repeater::make('accesos')->label('Tarjetas de acceso')->schema([
                Select::make('clave')->label('Bloque')->required()->native(false)->options([
                    'diagnostico' => 'Diagnóstico',
                    'marco-juridico' => 'Marco jurídico',
                    'documentos' => 'Documentos',
                    'inventario' => 'Inventario',
                    'glosario' => 'Glosario',
                ]),
                TextInput::make('etiqueta')->label('Texto')->required()->maxLength(120),
                Select::make('icono')->label('Ícono')->required()->native(false)->options([
                    'diagnostico' => 'Diagnóstico',
                    'juridico' => 'Marco jurídico',
                    'documentos' => 'Documentos',
                    'inventario' => 'Inventario',
                    'glosario' => 'Glosario',
                ]),
                TextInput::make('ancla')->label('Ancla')->required()->maxLength(80)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/'),
                TextInput::make('orden')->label('Orden')->numeric()->minValue(0)->default(0),
            ])->columns(2)->columnSpanFull()->addActionLabel('Agregar acceso')->collapsible()
                ->itemLabel(fn (array $state): ?string => $state['etiqueta'] ?? null),
        ];
    }

    /**
     * @return list<mixed>
     */
    private static function camposFases(): array
    {
        return [
            TextInput::make('fases_titulo')->label('Título de la sección')->maxLength(120)->columnSpanFull(),
            Repeater::make('fases')->label('Fases')->schema([
                TextInput::make('titulo')->label('Título')->required()->maxLength(120),
                Textarea::make('descripcion')->label('Descripción')->rows(3)->columnSpanFull(),
                TextInput::make('orden')->label('Orden')->numeric()->minValue(0)->default(0),
            ])->columnSpanFull()->addActionLabel('Agregar fase')->collapsible()
                ->itemLabel(fn (array $state): ?string => $state['titulo'] ?? null),
        ];
    }

    /**
     * @return list<mixed>
     */
    private static function camposDiagnostico(): array
    {
        return [
            Textarea::make('diagnostico_texto')->label('Texto')->rows(5)->columnSpanFull(),
            TextInput::make('diagnostico_enlace')->label('Enlace externo')->url()->nullable()->maxLength(500)->columnSpanFull(),
            FileUpload::make('diagnostico_archivo_path')
                ->label('Documento')
                ->disk('local')
                ->directory('micrositio/plan-estadistico/documentos')
                ->visibility('private')
                ->acceptedFileTypes(['application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                ->maxSize(10240)
                ->storeFileNamesIn('diagnostico_nombre_archivo')
                ->columnSpanFull(),
        ];
    }

    /**
     * @return list<mixed>
     */
    private static function camposNormas(): array
    {
        return [
            Repeater::make('normas')->label('Normas')->schema([
                TextInput::make('grupo')->label('Grupo')->required()->maxLength(80)->helperText('Departamental o Nacional.'),
                TextInput::make('norma')->label('Norma')->required()->maxLength(255)->columnSpanFull(),
                TextInput::make('anio')->label('Año')->maxLength(20),
                TextInput::make('orden')->label('Orden')->numeric()->minValue(0)->default(0),
                Textarea::make('descripcion')->label('Descripción')->rows(2)->columnSpanFull(),
                TextInput::make('enlace')->label('Enlace')->url()->nullable()->maxLength(500)->columnSpanFull(),
            ])->columns(2)->columnSpanFull()->addActionLabel('Agregar norma')->collapsible()
                ->itemLabel(fn (array $state): ?string => $state['norma'] ?? null),
        ];
    }

    /**
     * @return list<mixed>
     */
    private static function camposInventario(): array
    {
        return [
            TextInput::make('sicode_texto')->label('Texto del aviso SICODE')->maxLength(180)->columnSpanFull(),
            TextInput::make('sicode_url')->label('Enlace SICODE')->url()->nullable()->maxLength(500)->columnSpanFull(),
            Repeater::make('inventario')->label('Tarjetas')->schema([
                TextInput::make('titulo')->label('Título')->required()->maxLength(160)->columnSpanFull(),
                TextInput::make('conteo')->label('Cantidad')->numeric()->minValue(0)->nullable()
                    ->helperText('Vacío se muestra como [PENDIENTE]. Si es mayor que cero, el número abre el detalle.'),
                TextInput::make('orden')->label('Orden')->numeric()->minValue(0)->default(0),
                Textarea::make('detalle')->label('Detalle')->rows(4)->columnSpanFull()
                    ->helperText('Una línea por registro. Se abre en una ventana al pulsar la cantidad.'),
            ])->columns(2)->columnSpanFull()->addActionLabel('Agregar tarjeta')->collapsible()
                ->itemLabel(fn (array $state): ?string => $state['titulo'] ?? null),
        ];
    }

    /**
     * @return list<mixed>
     */
    private static function camposGobernanza(): array
    {
        return [
            TextInput::make('gobernanza_titulo')->label('Título')->maxLength(180)->columnSpanFull(),
            Textarea::make('gobernanza_acto')->label('Acto')->rows(3)->columnSpanFull(),
            Textarea::make('gobernanza_miembros')->label('Integrantes')->rows(5)->columnSpanFull(),
        ];
    }

    /**
     * @return list<mixed>
     */
    private static function camposIcet(): array
    {
        return [
            Toggle::make('icet_visible')->label('Mostrar el bloque ICET')->default(true)->columnSpanFull(),
            TextInput::make('icet_titulo')->label('Título')->maxLength(120),
            TextInput::make('icet_anio_base')->label('Año base')->numeric()->minValue(1900)->maxValue(2100),
            TextInput::make('icet_anio_comparado')->label('Año comparado')->numeric()->minValue(1900)->maxValue(2100),
            Textarea::make('icet_texto')->label('Texto')->rows(3)->columnSpanFull(),
            TextInput::make('icet_fuente')->label('Fuente')->maxLength(255)->columnSpanFull(),
            TextInput::make('icet_enlace_texto')->label('Texto del visor')->maxLength(120),
            TextInput::make('icet_enlace')->label('Enlace del visor')->url()->nullable()->maxLength(500),
            TextInput::make('icet_boletin_texto')->label('Texto del boletín')->maxLength(160),
            TextInput::make('icet_boletin_url')->label('Enlace del boletín')->url()->nullable()->maxLength(500)->columnSpanFull(),
            Repeater::make('icet_figuras')->label('Cifras')->schema([
                TextInput::make('indicador')->label('Componente')->required()->maxLength(160)->columnSpanFull(),
                TextInput::make('valor_base')->label('Valor del año base')->numeric()->nullable(),
                TextInput::make('valor_comparado')->label('Valor del año comparado')->numeric()->nullable(),
            ])->columns(2)->columnSpanFull()->addActionLabel('Agregar cifra')->collapsible()
                ->itemLabel(fn (array $state): ?string => $state['indicador'] ?? null),
        ];
    }

    /**
     * @return list<mixed>
     */
    private static function camposGlosario(): array
    {
        return [
            Repeater::make('glosario')->label('Términos')->schema([
                TextInput::make('termino')->label('Término')->maxLength(180)->columnSpanFull(),
                Textarea::make('definicion')->label('Definición')->rows(3)->columnSpanFull(),
                TextInput::make('orden')->label('Orden')->numeric()->minValue(0)->default(0),
            ])->columnSpanFull()->addActionLabel('Agregar término')->collapsible()
                ->itemLabel(fn (array $state): ?string => $state['termino'] ?? null),
        ];
    }

    /**
     * @return list<mixed>
     */
    private static function camposVisibilidad(): array
    {
        return [
            Toggle::make('mostrar_pendientes')->label('Mostrar los marcadores [PENDIENTE] en el sitio público')->default(true)->columnSpanFull()
                ->helperText('Si se apaga, el sitio oculta los textos vacíos y las filas marcadas como [PENDIENTE].'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMicrositioPlanEstadisticos::route('/'),
            'edit' => EditMicrositioPlanEstadistico::route('/{record}/edit'),
        ];
    }
}
