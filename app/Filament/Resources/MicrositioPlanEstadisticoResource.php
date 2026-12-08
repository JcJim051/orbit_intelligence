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
                ->content('Guarde el borrador y pulse Publicar. Los campos vacíos se ven como [PENDIENTE] si ese interruptor está activo. El video y los enlaces solo aparecen en el sitio cuando tienen contenido.')
                ->columnSpanFull(),
            Tabs::make('Contenido')->tabs([
                Tab::make('Hero')->schema(static::camposHero()),
                Tab::make('Documento destacado')->schema(static::camposDocumento()),
                Tab::make('Fases')->schema(static::camposFases()),
                Tab::make('Video')->schema(static::camposVideo()),
                Tab::make('Tarjetas')->schema(static::camposTarjetas()),
                Tab::make('Diagnóstico')->schema(static::camposDiagnostico()),
                Tab::make('Inventario')->schema(static::camposInventario()),
                Tab::make('Plan de acción')->schema(static::camposPlan()),
                Tab::make('Marco jurídico')->schema(static::camposNormas()),
                Tab::make('Comité')->schema(static::camposGobernanza()),
                Tab::make('ICET')->schema(static::camposIcet()),
                Tab::make('Enlaces')->schema(static::camposEnlaces()),
                Tab::make('Visibilidad')->schema(static::camposVisibilidad()),
            ])->columnSpanFull(),
        ];
    }

    /** @return list<mixed> */
    private static function camposHero(): array
    {
        return [
            TextInput::make('hero_eyebrow')->label('Antetítulo')->maxLength(180)->columnSpanFull(),
            TextInput::make('hero_titulo')->label('Título')->required()->maxLength(180)->columnSpanFull(),
            TextInput::make('hero_enfasis')->label('Palabra destacada en verde')->maxLength(80)->helperText('Si está dentro del título, se pinta de verde. Ejemplo: 2026–2028.'),
            Textarea::make('hero_definicion')->label('Subtítulo')->rows(3)->columnSpanFull(),
            Toggle::make('mostrar_mapa')->label('Mostrar el mapa de los 29 municipios')->default(true),
            FileUpload::make('hero_imagen_path')->label('Foto de fondo')->disk('public')->directory('micrositio/plan-estadistico')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120)->columnSpanFull(),
            TextInput::make('hero_imagen_alt')->label('Texto alternativo')->maxLength(180)->columnSpanFull(),
            TextInput::make('hero_credito')->label('Crédito de la foto')->maxLength(255)->columnSpanFull(),
        ];
    }

    /** @return list<mixed> */
    private static function camposDocumento(): array
    {
        return [
            TextInput::make('documento_etiqueta')->label('Rótulo')->maxLength(120),
            TextInput::make('documento_aprobacion')->label('Línea de aprobación')->maxLength(180),
            TextInput::make('documento_detalle')->label('Línea secundaria')->maxLength(255)->columnSpanFull(),
            TextInput::make('documento_titulo')->label('Título')->required()->maxLength(255)->columnSpanFull(),
            DatePicker::make('documento_fecha')->label('Fecha del acto de aprobación')->native(false)->displayFormat('d/m/Y')->helperText('Vacío se muestra como [PENDIENTE].'),
            TextInput::make('documento_enlace')->label('Enlace')->url()->nullable()->maxLength(500)->columnSpanFull(),
            FileUpload::make('documento_archivo_path')->label('Archivo')->disk('public')->directory('micrositio/plan-estadistico/documentos')->acceptedFileTypes(['application/pdf'])->maxSize(20480)->storeFileNamesIn('documento_nombre_archivo')->columnSpanFull(),
        ];
    }

    /** @return list<mixed> */
    private static function camposFases(): array
    {
        return [
            TextInput::make('fases_titulo')->label('Título de la sección')->maxLength(180)->columnSpanFull(),
            TextInput::make('fases_fuente')->label('Línea de fuente')->maxLength(255)->columnSpanFull(),
            Repeater::make('fases')->label('Fases')->schema([
                TextInput::make('titulo')->label('Título')->required()->maxLength(120),
                Textarea::make('descripcion')->label('Descripción')->rows(2),
                TextInput::make('orden')->label('Orden')->numeric()->minValue(0)->default(0),
            ])->columnSpanFull()->addActionLabel('Agregar fase')->collapsible()->itemLabel(fn (array $state): ?string => $state['titulo'] ?? null),
        ];
    }

    /** @return list<mixed> */
    private static function camposVideo(): array
    {
        return [
            TextInput::make('video_titulo')->label('Título')->maxLength(180)->columnSpanFull(),
            Textarea::make('video_descripcion')->label('Descripción breve')->rows(3)->columnSpanFull(),
            TextInput::make('video_url')->label('URL de YouTube o Vimeo')->url()->nullable()->maxLength(500)->columnSpanFull()->helperText('Si está vacía y no hay archivo, la sección no se muestra.'),
            FileUpload::make('video_archivo_path')->label('Video MP4')->disk('public')->directory('micrositio/plan-estadistico/video')->acceptedFileTypes(['video/mp4'])->maxSize(51200)->columnSpanFull(),
            FileUpload::make('video_poster_path')->label('Imagen de portada')->disk('public')->directory('micrositio/plan-estadistico/video')->image()->maxSize(4096)->columnSpanFull(),
            TextInput::make('video_pie')->label('Pie o fuente')->maxLength(255)->columnSpanFull(),
        ];
    }

    /** @return list<mixed> */
    private static function camposTarjetas(): array
    {
        return [
            TextInput::make('documentos_por_pagina')->label('Documentos por página')->numeric()->minValue(1)->maxValue(50)->default(4)->helperText('Cuántos documentos muestra la tarjeta antes de pasar a la siguiente página.'),
            Repeater::make('tarjetas')->label('Tarjetas numeradas')->schema([
                Select::make('clave')->label('Bloque')->required()->native(false)->options([
                    'diagnostico' => 'Diagnóstico',
                    'inventario' => 'Inventario',
                    'accion' => 'Plan de acción',
                    'marco' => 'Marco jurídico',
                    'documentos' => 'Documentos',
                    'comite' => 'Comité',
                    'icet' => 'ICET',
                ]),
                TextInput::make('numero')->label('Número')->maxLength(8),
                TextInput::make('titulo')->label('Título')->required()->maxLength(180),
                TextInput::make('orden')->label('Orden')->numeric()->minValue(0)->default(0),
                Toggle::make('visible')->label('Visible')->default(true),
            ])->columns(2)->columnSpanFull()->addActionLabel('Agregar tarjeta')->collapsible()->itemLabel(fn (array $state): ?string => $state['titulo'] ?? null),
        ];
    }

    /** @return list<mixed> */
    private static function camposDiagnostico(): array
    {
        return [
            Repeater::make('diagnostico_items')->label('Ítems')->schema([
                TextInput::make('numero')->label('Número')->maxLength(8),
                TextInput::make('titulo')->label('Título')->required()->maxLength(180),
                Textarea::make('texto')->label('Texto')->rows(2)->columnSpanFull(),
                TextInput::make('orden')->label('Orden')->numeric()->minValue(0)->default(0),
            ])->columnSpanFull()->addActionLabel('Agregar ítem')->collapsible(),
            TextInput::make('diagnostico_caja_titulo')->label('Título de la caja')->maxLength(180),
            Textarea::make('diagnostico_caja_texto')->label('Texto de la caja')->rows(2),
            TextInput::make('diagnostico_fuente')->label('Fuente')->maxLength(255)->columnSpanFull(),
            Textarea::make('diagnostico_texto')->label('Texto adicional')->rows(3)->columnSpanFull(),
            TextInput::make('diagnostico_enlace')->label('Enlace del documento')->url()->nullable()->maxLength(500)->columnSpanFull(),
            FileUpload::make('diagnostico_archivo_path')->label('Documento')->disk('public')->directory('micrositio/plan-estadistico/documentos')->acceptedFileTypes(['application/pdf'])->maxSize(20480)->storeFileNamesIn('diagnostico_nombre_archivo')->columnSpanFull(),
        ];
    }

    /** @return list<mixed> */
    private static function camposInventario(): array
    {
        return [
            TextInput::make('sicode_texto')->label('Texto del botón SICODE')->maxLength(180),
            TextInput::make('sicode_url')->label('Enlace SICODE')->url()->nullable()->maxLength(500),
            Repeater::make('inventario')->label('Subtarjetas')->schema([
                TextInput::make('titulo')->label('Título')->required()->maxLength(160)->columnSpanFull(),
                TextInput::make('conteo')->label('Cantidad')->numeric()->minValue(0)->nullable()->helperText('Vacío se muestra como [PENDIENTE]. Si es mayor que cero y hay detalle, la cantidad abre el modal.'),
                TextInput::make('fuente')->label('Fuente')->maxLength(180),
                TextInput::make('orden')->label('Orden')->numeric()->minValue(0)->default(0),
                Textarea::make('detalle')->label('Líneas de texto')->rows(3)->columnSpanFull()->helperText('Una línea por registro, para listas sin columnas.'),
                Textarea::make('resumen')->label('Resumen del modal')->rows(3)->columnSpanFull(),
                TextInput::make('nota')->label('Nota del modal')->maxLength(255)->columnSpanFull(),
                Repeater::make('cuellos')->label('Cuellos de botella')->schema([
                    TextInput::make('texto')->label('Texto')->required()->maxLength(255)->columnSpanFull(),
                    TextInput::make('orden')->label('Orden')->numeric()->minValue(0)->default(0),
                ])->columnSpanFull()->addActionLabel('Agregar cuello de botella')->collapsible()->collapsed(),
                Repeater::make('registros')->label('Registros del listado')->schema([
                    TextInput::make('codigo')->label('Código')->maxLength(180),
                    TextInput::make('nombre')->label('Nombre')->required()->maxLength(255)->columnSpanFull(),
                    TextInput::make('area')->label('Área temática')->maxLength(80),
                    TextInput::make('tema')->label('Tema')->maxLength(180),
                    TextInput::make('entidad')->label('Entidad responsable')->maxLength(255)->columnSpanFull(),
                    TextInput::make('orden')->label('Orden')->numeric()->minValue(0)->default(0),
                ])->columns(2)->columnSpanFull()->addActionLabel('Agregar registro')->collapsible()->collapsed()->itemLabel(fn (array $state): ?string => self::etiquetaRegistro($state)),
            ])->columns(2)->columnSpanFull()->addActionLabel('Agregar subtarjeta')->collapsible()->itemLabel(fn (array $state): ?string => $state['titulo'] ?? null),
        ];
    }

    /** @return list<mixed> */
    private static function camposPlan(): array
    {
        return [
            TextInput::make('plan_resumen')->label('Resumen')->maxLength(180)->columnSpanFull(),
            TextInput::make('plan_bpin')->label('Proyecto de inversión')->maxLength(180)->columnSpanFull(),
            Repeater::make('plan_lineas')->label('Líneas')->schema([
                TextInput::make('numero')->label('Número')->maxLength(8),
                TextInput::make('titulo')->label('Línea')->required()->maxLength(180),
                Textarea::make('texto')->label('Texto')->rows(2)->columnSpanFull(),
                TextInput::make('orden')->label('Orden')->numeric()->minValue(0)->default(0),
            ])->columnSpanFull()->addActionLabel('Agregar línea')->collapsible(),
        ];
    }

    /** @return list<mixed> */
    private static function camposNormas(): array
    {
        return [
            TextInput::make('normas_fuente')->label('Fuente')->maxLength(255)->columnSpanFull(),
            Repeater::make('normas')->label('Normas')->schema([
                TextInput::make('grupo')->label('Grupo')->required()->maxLength(80),
                TextInput::make('orden')->label('Orden')->numeric()->minValue(0)->default(0),
                TextInput::make('norma')->label('Norma')->required()->maxLength(255)->columnSpanFull(),
                TextInput::make('anio')->label('Año')->maxLength(20),
                Textarea::make('descripcion')->label('Descripción')->rows(2)->columnSpanFull(),
                TextInput::make('enlace')->label('Enlace')->url()->nullable()->maxLength(500)->columnSpanFull(),
            ])->columns(2)->columnSpanFull()->addActionLabel('Agregar norma')->collapsible()->itemLabel(fn (array $state): ?string => $state['norma'] ?? null),
        ];
    }

    /** @return list<mixed> */
    private static function camposGobernanza(): array
    {
        return [
            Textarea::make('gobernanza_intro')->label('Introducción')->rows(2)->columnSpanFull(),
            TextInput::make('gobernanza_fuente')->label('Fuente')->maxLength(255)->columnSpanFull(),
            TextInput::make('gobernanza_caja_titulo')->label('Título de la caja')->maxLength(180)->columnSpanFull(),
            Textarea::make('gobernanza_caja_texto')->label('Texto de la caja')->rows(2)->columnSpanFull(),
            Textarea::make('gobernanza_acto')->label('Acto')->rows(2)->columnSpanFull(),
            Textarea::make('gobernanza_miembros')->label('Integrantes')->rows(3)->columnSpanFull(),
        ];
    }

    /** @return list<mixed> */
    private static function camposIcet(): array
    {
        return [
            Toggle::make('icet_visible')->label('Mostrar el bloque ICET')->default(true)->columnSpanFull(),
            TextInput::make('icet_anio_base')->label('Año base')->numeric()->minValue(1900)->maxValue(2100),
            TextInput::make('icet_anio_comparado')->label('Año comparado')->numeric()->minValue(1900)->maxValue(2100),
            TextInput::make('icet_fuente')->label('Fuente')->maxLength(255)->columnSpanFull(),
            TextInput::make('icet_boletin_url')->label('Enlace del boletín')->url()->nullable()->maxLength(500)->columnSpanFull(),
            TextInput::make('icet_enlace_texto')->label('Texto del visor')->maxLength(120),
            TextInput::make('icet_enlace')->label('Enlace del visor')->url()->nullable()->maxLength(500),
            Repeater::make('icet_figuras')->label('Cifras')->schema([
                TextInput::make('indicador')->label('Componente')->required()->maxLength(160)->columnSpanFull()->helperText('La fila ICET se muestra como la cifra grande.'),
                TextInput::make('valor_base')->label('Valor del año base')->numeric()->nullable(),
                TextInput::make('valor_comparado')->label('Valor del año comparado')->numeric()->nullable(),
            ])->columns(2)->columnSpanFull()->addActionLabel('Agregar cifra')->collapsible(),
        ];
    }

    /** @return list<mixed> */
    private static function camposEnlaces(): array
    {
        return [
            TextInput::make('enlaces_titulo')->label('Título')->maxLength(120),
            TextInput::make('enlaces_subtitulo')->label('Subtítulo')->maxLength(180),
            Repeater::make('enlaces')->label('Logos')->schema([
                FileUpload::make('logo')->label('Logo')->disk('public')->directory('micrositio/plan-estadistico/logos')->image()->maxSize(2048),
                TextInput::make('nombre')->label('Nombre')->required()->maxLength(180),
                TextInput::make('url')->label('Enlace')->required()->url()->maxLength(500)->columnSpanFull(),
                TextInput::make('orden')->label('Orden')->numeric()->minValue(0)->default(0),
                Toggle::make('visible')->label('Visible')->default(true),
            ])->columnSpanFull()->addActionLabel('Agregar enlace')->collapsible()->itemLabel(fn (array $state): ?string => $state['nombre'] ?? null)
                ->helperText('Si no hay enlaces visibles, la franja no se muestra.'),
        ];
    }

    /** @return list<mixed> */
    private static function camposVisibilidad(): array
    {
        return [
            Toggle::make('mostrar_pendientes')->label('Mostrar los marcadores [PENDIENTE] en el sitio público')->default(true)->columnSpanFull(),
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private static function etiquetaRegistro(array $state): ?string
    {
        $codigo = trim((string) ($state['codigo'] ?? ''));
        $nombre = trim((string) ($state['nombre'] ?? ''));

        if ($codigo === '' && $nombre === '') {
            return null;
        }

        return $codigo !== '' ? $codigo.' — '.$nombre : $nombre;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMicrositioPlanEstadisticos::route('/'),
            'edit' => EditMicrositioPlanEstadistico::route('/{record}/edit'),
        ];
    }
}
