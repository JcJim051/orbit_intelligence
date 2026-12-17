<?php

use App\Http\Controllers\Micrositio\ContadoresMicrositioController;
use App\Http\Controllers\Micrositio\MapaInicioController;
use App\Http\Controllers\Micrositio\PlanEstadisticoController;
use App\Http\Controllers\MicrositioController;
use App\Http\Controllers\MicrositioExcelController;
use App\Http\Controllers\MicrositioSiidController;
use App\Http\Controllers\PasivaAnaliticaController;
use App\Http\Controllers\PublicGeoViewerCatalogController;
use App\Http\Controllers\PublicSpatialAnalysisController;
use App\Http\Controllers\SupersetGuestTokenController;
use App\Http\Middleware\SiidEmbedSecurityHeaders;
use Illuminate\Support\Facades\Route;

Route::prefix('micrositio')->name('micrositio.')->group(function () {
    Route::get('/', [MicrositioController::class, 'inicio'])->name('inicio');
    Route::get('/mapa-inicio/datos.json', [MapaInicioController::class, 'datos'])->name('mapa.datos');
    Route::get('/mapa-inicio/municipios.geojson', [MapaInicioController::class, 'municipios'])->name('mapa.municipios');
    Route::get('/mapa-inicio/colombia.geojson', [MapaInicioController::class, 'colombia'])->name('mapa.colombia');
    Route::get('/contadores/{origen}', [ContadoresMicrositioController::class, 'detalle'])
        ->middleware('throttle:micrositio-contadores')
        ->name('contadores.detalle');
    Route::get('/politicas-publicas', [MicrositioController::class, 'politicas'])->name('politicas');
    Route::get('/plan-estadistico', [PlanEstadisticoController::class, 'show'])->name('plan-estadistico');
    Route::get('/plan-estadistico/archivos/{cual}', [PlanEstadisticoController::class, 'archivo'])
        ->whereIn('cual', ['documento', 'diagnostico'])
        ->name('plan-estadistico.archivo');
    Route::get('/politicas-publicas/{slug}/documentos/{indice}', [MicrositioController::class, 'documentoPolitica'])->whereNumber('indice')->name('politicas.documento');
    Route::get('/indicadores', [MicrositioSiidController::class, 'index'])->name('indicadores');
    Route::get('/indicadores/{codigo}', [MicrositioSiidController::class, 'legacy'])->name('indicadores.legacy');
    Route::get('/indicadores/{codigo}/datos.csv', [MicrositioController::class, 'csv'])->name('indicadores.csv');
    Route::get('/indicadores/{codigo}/token', [SupersetGuestTokenController::class, 'publico'])
        ->middleware('throttle:superset-guest')
        ->name('indicadores.token');
    Route::get('/datos-abiertos/pasiva.csv', [MicrositioController::class, 'datosAbiertos'])->name('datos-abiertos');
    Route::get('/publicaciones/{publicacion}/archivo', [MicrositioController::class, 'archivo'])->whereNumber('publicacion')->name('publicaciones.archivo');
    Route::get('/publicaciones', [MicrositioController::class, 'publicaciones'])->name('publicaciones');
    Route::get('/banner', [MicrositioController::class, 'banner'])->name('banner');
    Route::get('/geovisores', [PublicGeoViewerCatalogController::class, 'index'])->name('geovisores.index');
    Route::get('/geovisores/{geoViewer:slug}', [PublicGeoViewerCatalogController::class, 'show'])->name('geovisores.show');
    Route::get('/analisis-geoespacial', [PublicSpatialAnalysisController::class, 'index'])->name('analisis-geoespacial.index');
    Route::post('/analisis-geoespacial', [PublicSpatialAnalysisController::class, 'store'])
        ->middleware('throttle:public-spatial-analysis')->name('analisis-geoespacial.store');
    Route::get('/analisis-geoespacial/{token}/estado', [PublicSpatialAnalysisController::class, 'status'])->name('analisis-geoespacial.status');
    Route::get('/analisis-geoespacial/{token}/informe.pdf', [PublicSpatialAnalysisController::class, 'pdf'])->name('analisis-geoespacial.pdf');
    Route::middleware(SiidEmbedSecurityHeaders::class)->group(function (): void {
        Route::get('/siid', [MicrositioSiidController::class, 'index'])->name('siid.index');
        Route::get('/siid/indicadores/{publicacion}', [MicrositioSiidController::class, 'show'])->whereNumber('publicacion')->name('siid.show');
        Route::get('/siid/indicadores/{publicacion}/token', [MicrositioSiidController::class, 'token'])->whereNumber('publicacion')->middleware('throttle:superset-guest')->name('siid.token');
    });
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/micrositio/tableros/{codigo}/token', [SupersetGuestTokenController::class, 'autenticado'])
        ->middleware('throttle:superset-guest')
        ->name('micrositio.tableros.token');
    Route::post('/analitica/pasiva', [PasivaAnaliticaController::class, 'store'])
        ->middleware('throttle:uploads')
        ->name('analitica.pasiva.store');
    Route::get('/gestion/micrositio/{seccion}/exportar', [MicrositioExcelController::class, 'exportar'])->name('micrositio.excel.exportar');
    Route::get('/gestion/micrositio/{seccion}/plantilla', [MicrositioExcelController::class, 'plantilla'])->name('micrositio.excel.plantilla');
    Route::post('/gestion/micrositio/{seccion}/importar', [MicrositioExcelController::class, 'importar'])->name('micrositio.excel.importar');
});
