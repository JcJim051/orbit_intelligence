<?php

namespace Tests\Feature\Intelligence;

use App\Enums\EstadoReporteProyecto;
use App\Enums\EstadoRevisionPasiva;
use App\Enums\OrigenCambioTecho;
use App\Enums\UserRole;
use App\Filament\Pages\Workspace;
use App\Models\Actividad;
use App\Models\ActividadProgramacion;
use App\Models\AvanceFisico;
use App\Models\Dependencia;
use App\Models\EjecucionFinanciera;
use App\Models\FuenteFinanciacion;
use App\Models\MetaProducto;
use App\Models\Municipio;
use App\Models\PasivaCarga;
use App\Models\PasivaLinea;
use App\Models\PlanIndicativoMeta;
use App\Models\Proyecto;
use App\Models\ProyectoTrazador;
use App\Models\ReporteProyecto;
use App\Models\ReporteProyectoDistribucion;
use App\Models\ReporteProyectoTrazadorDistribucion;
use App\Models\Seguimiento;
use App\Models\Techo;
use App\Models\TechoHistorial;
use App\Models\Trazador;
use App\Models\TrazadorCategoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeguimientoDependenciaReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_avance_fisico_de_la_vigencia_usa_toda_la_programacion_del_plan_indicativo(): void
    {
        [$admin, $dependencia, $seguimiento, $metaReportada] = $this->escenarioConAvance(11, 4);
        $metaPendiente = MetaProducto::factory()->create(['dependencia_id' => $dependencia->id]);
        PlanIndicativoMeta::query()->create([
            'meta_producto_id' => $metaReportada->id,
            'vigencia' => 2026,
            'valor_programado' => 4,
        ]);
        PlanIndicativoMeta::query()->create([
            'meta_producto_id' => $metaPendiente->id,
            'vigencia' => 2026,
            'valor_programado' => 36,
        ]);

        $response = $this->actingAs($admin)->get($this->reportUrl($dependencia, $seguimiento));

        $response
            ->assertSee('Avance físico vigencia')
            ->assertSee('27,5 %')
            ->assertSee('11,00 reportado / 40,00 programado');
    }

    public function test_porcentaje_de_avance_fisico_de_la_vigencia_no_supera_el_cien_por_ciento(): void
    {
        [$admin, $dependencia, $seguimiento, $metaReportada] = $this->escenarioConAvance(11, 4);
        PlanIndicativoMeta::query()->create([
            'meta_producto_id' => $metaReportada->id,
            'vigencia' => 2026,
            'valor_programado' => 4,
        ]);

        $response = $this->actingAs($admin)->get($this->reportUrl($dependencia, $seguimiento));

        $response
            ->assertSee('100,0 %')
            ->assertSee('11,00 reportado / 4,00 programado')
            ->assertDontSee('275,0 %');
    }

    public function test_corte_sin_plan_indicativo_conserva_la_programacion_de_actividades(): void
    {
        [$admin, $dependencia, $seguimiento] = $this->escenarioConAvance(2, 4);

        $response = $this->actingAs($admin)->get($this->reportUrl($dependencia, $seguimiento));

        $response
            ->assertSee('50,0 %')
            ->assertSee('2,00 reportado / 4,00 programado');
    }

    public function test_ejecucion_financiera_usa_la_pasiva_del_proyecto_y_recalcula_el_porcentaje_con_el_techo_editado(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $dependencia = Dependencia::factory()->create();
        $seguimiento = Seguimiento::factory()->create(['created_by' => $admin->id]);
        $proyecto = Proyecto::factory()->create();
        $dependencia->proyectos()->attach($proyecto);
        $fuente = FuenteFinanciacion::factory()->create();
        $carga = PasivaCarga::query()->create([
            'seguimiento_id' => $seguimiento->id,
            'disk' => 'local',
            'path' => 'pruebas/pasiva.xlsx',
            'nombre_original' => 'pasiva.xlsx',
            'bytes' => 100,
            'sha256' => str_repeat('a', 64),
            'base_techo' => 'apropiacion_definitiva',
            'es_vigente' => false,
            'uploaded_by' => $admin->id,
        ]);
        $techo = Techo::query()->withoutGlobalScopes()->create([
            'seguimiento_id' => $seguimiento->id,
            'proyecto_id' => $proyecto->id,
            'fuente_financiacion_id' => $fuente->id,
            'dependencia_id' => $dependencia->id,
            'valor_pasiva' => 1000,
            'base' => 'pasiva',
            'pasiva_carga_id' => $carga->id,
        ]);
        PasivaLinea::query()->withoutGlobalScopes()->create([
            'pasiva_carga_id' => $carga->id,
            'seguimiento_id' => $seguimiento->id,
            'fila' => 2,
            'identificacion_presupuestal' => 'PRUEBA-001',
            'bpin' => $proyecto->bpin,
            'es_inversion' => true,
            'fuente_financiacion_id' => $fuente->id,
            'dependencia_id' => $dependencia->id,
            'proyecto_id' => $proyecto->id,
            'techo_id' => $techo->id,
            'compromisos' => 600,
            'obligaciones' => 400,
            'pagos' => 300,
            'estado_revision' => EstadoRevisionPasiva::Asignada,
        ]);

        $this->actingAs($admin)
            ->get($this->reportUrl($dependencia, $seguimiento))
            ->assertOk()
            ->assertSee('$600')
            ->assertSee('60,0 % del techo $1.000');

        $techo->update(['valor_ajuste' => 2000]);

        $this->get($this->reportUrl($dependencia, $seguimiento))
            ->assertOk()
            ->assertSee('$600')
            ->assertSee('30,0 % del techo $2.000');
    }

    public function test_admin_inversion_crea_techos_manuales_por_fuente_y_habilita_el_reporte(): void
    {
        $adminInversion = User::factory()->create(['role' => UserRole::InvestmentReviewer]);
        $dependencia = Dependencia::factory()->create();
        $adminInversion->dependencias()->attach($dependencia);
        $seguimiento = Seguimiento::factory()->create(['created_by' => $adminInversion->id]);
        $proyecto = Proyecto::factory()->create();
        $dependencia->proyectos()->attach($proyecto);
        $fuentePropia = FuenteFinanciacion::factory()->create(['codigo' => '20']);
        $fuenteSgr = FuenteFinanciacion::factory()->sgr()->create(['codigo' => '00AD']);
        $fuenteInactiva = FuenteFinanciacion::factory()->create(['activo' => false]);
        $crearUrl = route('intelligence.reporte-mensual.techos.create-manual', [$seguimiento, $dependencia, $proyecto]);

        $this->actingAs($adminInversion)
            ->get($this->reportUrl($dependencia, $seguimiento))
            ->assertOk()
            ->assertSee('Crear techo')
            ->assertSee($crearUrl, false);

        $this->get($crearUrl)
            ->assertOk()
            ->assertSee($fuentePropia->etiqueta())
            ->assertSee($fuenteSgr->etiqueta())
            ->assertDontSee($fuenteInactiva->etiqueta());

        $this->post(route('intelligence.reporte-mensual.techos.store-manual', [$seguimiento, $dependencia, $proyecto]), [
            'techos' => [
                ['fuente_financiacion_id' => $fuentePropia->id, 'valor' => 125000000, 'comprometido' => 80000000, 'obligado' => 50000000],
                ['fuente_financiacion_id' => $fuenteSgr->id, 'valor' => 35000000, 'comprometido' => 20000000, 'obligado' => 10000000],
            ],
            'motivo' => 'Valores no incluidos en las pasivas disponibles para este corte.',
        ])->assertRedirect($this->reportUrl($dependencia, $seguimiento));

        $this->assertSame(2, Techo::query()->withoutGlobalScopes()->count());
        $this->assertDatabaseHas('techos', [
            'seguimiento_id' => $seguimiento->id,
            'proyecto_id' => $proyecto->id,
            'dependencia_id' => $dependencia->id,
            'fuente_financiacion_id' => $fuentePropia->id,
            'valor_ajuste' => 125000000,
            'valor_comprometido_manual' => 80000000,
            'valor_obligado_manual' => 50000000,
            'base' => 'manual',
        ]);
        $this->assertSame(2, TechoHistorial::query()->withoutGlobalScopes()->where('user_id', $adminInversion->id)->count());

        $this->get($this->reportUrl($dependencia, $seguimiento))
            ->assertOk()
            ->assertSee('Abrir reporte')
            ->assertDontSee('Crear techo');

        $this->get(Workspace::getUrl([
            'workspace' => 'seguimiento-proyecto-reportar',
            'record' => $seguimiento->id.'-'.$proyecto->id,
            'dependencia' => $dependencia->id,
        ]))
            ->assertOk()
            ->assertSee('$125.000.000,00')
            ->assertSee('$80.000.000,00')
            ->assertSee('$50.000.000,00');
    }

    public function test_administrador_tecnico_gerente_inversion_y_admin_inversion_asignado_pueden_crear_techos_manuales(): void
    {
        $dependencia = Dependencia::factory()->create();
        $seguimiento = Seguimiento::factory()->create();
        $proyecto = Proyecto::factory()->create();
        $dependencia->proyectos()->attach($proyecto);
        $url = route('intelligence.reporte-mensual.techos.create-manual', [$seguimiento, $dependencia, $proyecto]);

        $adminTecnico = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($adminTecnico)->get($url)->assertOk();

        $gerenteInversion = User::factory()->create(['role' => UserRole::InvestmentManager]);
        $this->actingAs($gerenteInversion)
            ->get($this->reportUrl($dependencia, $seguimiento))
            ->assertOk()
            ->assertSee('Crear techo');
        $this->get($url)->assertOk();

        $adminInversionNoAsignado = User::factory()->create(['role' => UserRole::InvestmentReviewer]);
        $this->actingAs($adminInversionNoAsignado)->get($url)->assertForbidden();

        $adminInversionAsignado = User::factory()->create(['role' => UserRole::InvestmentReviewer]);
        $adminInversionAsignado->dependencias()->attach($dependencia);
        $this->actingAs($adminInversionAsignado)->get($url)->assertOk();
    }

    public function test_inversion_puede_agregar_una_fuente_a_un_proyecto_con_techo_y_reabre_el_reporte(): void
    {
        [$admin, $dependencia, $seguimiento, $proyecto, $fuente, $techo] = $this->escenarioGestionTecho();
        $otraFuente = FuenteFinanciacion::factory()->create(['codigo' => '21']);
        $reporte = ReporteProyecto::query()->create([
            'seguimiento_id' => $seguimiento->id,
            'proyecto_id' => $proyecto->id,
            'dependencia_id' => $dependencia->id,
            'estado' => EstadoReporteProyecto::Aprobado,
            'reportado_por' => $admin->id,
            'reportado_at' => now(),
            'revisado_por' => $admin->id,
            'revisado_at' => now(),
        ]);
        $url = route('intelligence.reporte-mensual.techos.create-manual', [$seguimiento, $dependencia, $proyecto]);

        $this->actingAs($admin)->get($this->reportUrl($dependencia, $seguimiento))
            ->assertOk()
            ->assertSee('Administrar fuentes');

        $this->get($url)
            ->assertOk()
            ->assertSee('Administrar fuentes y techos')
            ->assertSee($fuente->etiqueta())
            ->assertSee($otraFuente->etiqueta());

        $this->post(route('intelligence.reporte-mensual.techos.store-manual', [$seguimiento, $dependencia, $proyecto]), [
            'techos' => [[
                'fuente_financiacion_id' => $otraFuente->id,
                'valor' => 500,
                'comprometido' => 300,
                'obligado' => 200,
            ]],
            'motivo' => 'Fuente faltante identificada durante la revisión financiera.',
        ])->assertRedirect($this->reportUrl($dependencia, $seguimiento));

        $this->assertSame(2, Techo::query()->count());
        $reporte->refresh();
        $this->assertSame(EstadoReporteProyecto::Borrador, $reporte->estado);
        $this->assertNull($reporte->reportado_at);
        $this->assertNull($reporte->revisado_at);
        $this->assertNotNull($techo->fresh());
    }

    public function test_retirar_fuente_sin_uso_conserva_historial_limpia_ceros_y_permite_restaurarla_manualmente(): void
    {
        [$admin, $dependencia, $seguimiento, $proyecto, $fuente, $techo] = $this->escenarioGestionTecho();
        $actividad = Actividad::factory()->create(['proyecto_id' => $proyecto->id, 'dependencia_id' => $dependencia->id]);
        $reporte = ReporteProyecto::query()->create([
            'seguimiento_id' => $seguimiento->id,
            'proyecto_id' => $proyecto->id,
            'dependencia_id' => $dependencia->id,
            'estado' => EstadoReporteProyecto::Aprobado,
            'reportado_por' => $admin->id,
            'reportado_at' => now(),
            'revisado_por' => $admin->id,
            'revisado_at' => now(),
        ]);
        ActividadProgramacion::query()->create(['actividad_id' => $actividad->id, 'fuente_financiacion_id' => $fuente->id, 'vigencia' => $seguimiento->vigencia, 'valor_asignado' => 0]);
        EjecucionFinanciera::query()->create(['reporte_proyecto_id' => $reporte->id, 'actividad_id' => $actividad->id, 'fuente_financiacion_id' => $fuente->id, 'comprometido' => 0, 'obligado' => 0, 'pagado' => 0]);
        $carga = PasivaCarga::query()->create(['seguimiento_id' => $seguimiento->id, 'entidad_origen' => 'general', 'disk' => 'local', 'path' => 'pasiva/prueba.xlsx', 'nombre_original' => 'prueba.xlsx', 'bytes' => 10, 'sha256' => str_repeat('b', 64), 'base_techo' => 'apropiacion_definitiva', 'es_vigente' => false, 'uploaded_by' => $admin->id]);
        $techo->update(['base' => 'apropiacion_definitiva', 'pasiva_carga_id' => $carga->id, 'lineas_count' => 1]);
        $linea = PasivaLinea::query()->withoutGlobalScopes()->create(['pasiva_carga_id' => $carga->id, 'seguimiento_id' => $seguimiento->id, 'fila' => 1, 'identificacion_presupuestal' => '00 - 2.3.01 - 20', 'codigo_fuente' => $fuente->codigo, 'bpin' => $proyecto->bpin, 'es_inversion' => true, 'fuente_financiacion_id' => $fuente->id, 'dependencia_id' => $dependencia->id, 'proyecto_id' => $proyecto->id, 'techo_id' => $techo->id, 'apropiacion_definitiva' => 1000, 'estado_revision' => EstadoRevisionPasiva::Asignada]);

        $this->actingAs($admin)->delete(route('intelligence.reporte-mensual.techos.destroy', $techo), [
            'motivo' => 'Fuente creada por error durante la preparación del corte mensual.',
        ])->assertRedirect($this->reportUrl($dependencia, $seguimiento));

        $this->assertNull(Techo::query()->find($techo->id));
        $this->assertNotNull(Techo::withTrashed()->find($techo->id)?->deleted_at);
        $this->assertDatabaseHas('techo_historial', ['techo_id' => $techo->id, 'origen' => OrigenCambioTecho::RetiroManual->value, 'valor_nuevo' => 0]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'reporte_sectorial.techo_retirado']);
        $this->assertDatabaseCount('actividad_programaciones', 0);
        $this->assertDatabaseCount('ejecuciones_financieras', 0);
        $this->assertNull($linea->fresh()->techo_id);
        $this->assertSame(EstadoReporteProyecto::Borrador, $reporte->fresh()->estado);

        $this->post(route('intelligence.reporte-mensual.techos.store-manual', [$seguimiento, $dependencia, $proyecto]), [
            'techos' => [[
                'fuente_financiacion_id' => $fuente->id,
                'valor' => 900,
                'comprometido' => 600,
                'obligado' => 400,
            ]],
            'motivo' => 'La fuente fue verificada y debe restaurarse en el proyecto.',
        ])->assertSessionHasNoErrors();

        $restaurado = Techo::query()->sole();
        $this->assertSame($techo->id, $restaurado->id);
        $this->assertSame('900.00', $restaurado->valor);
    }

    public function test_no_permite_retirar_una_fuente_con_uso_financiero_regional_o_trazador(): void
    {
        [$admin, $dependencia, $seguimiento, $proyecto, $fuente, $techo] = $this->escenarioGestionTecho();
        $actividad = Actividad::factory()->create(['proyecto_id' => $proyecto->id, 'dependencia_id' => $dependencia->id]);
        $reporte = ReporteProyecto::query()->create(['seguimiento_id' => $seguimiento->id, 'proyecto_id' => $proyecto->id, 'dependencia_id' => $dependencia->id]);
        ActividadProgramacion::query()->create(['actividad_id' => $actividad->id, 'fuente_financiacion_id' => $fuente->id, 'vigencia' => $seguimiento->vigencia, 'valor_asignado' => 1]);
        EjecucionFinanciera::query()->create(['reporte_proyecto_id' => $reporte->id, 'actividad_id' => $actividad->id, 'fuente_financiacion_id' => $fuente->id, 'comprometido' => 1, 'obligado' => 1, 'pagado' => 0]);
        $municipio = Municipio::factory()->create();
        ReporteProyectoDistribucion::query()->create(['reporte_proyecto_id' => $reporte->id, 'actividad_id' => $actividad->id, 'fuente_financiacion_id' => $fuente->id, 'municipio_id' => $municipio->id, 'programado' => 1, 'comprometido' => 1, 'obligado' => 1, 'pagado' => 0, 'cantidad' => 1]);
        $trazador = Trazador::query()->create(['codigo' => 'TD-PRUEBA', 'nombre' => 'Trazador de prueba']);
        $categoria = TrazadorCategoria::query()->create(['trazador_id' => $trazador->id, 'nombre' => 'Categoría de prueba']);
        $proyectoTrazador = ProyectoTrazador::query()->create(['proyecto_id' => $proyecto->id, 'trazador_id' => $trazador->id, 'activo' => true]);
        ReporteProyectoTrazadorDistribucion::query()->create(['reporte_proyecto_id' => $reporte->id, 'proyecto_trazador_id' => $proyectoTrazador->id, 'trazador_categoria_id' => $categoria->id, 'fuente_financiacion_id' => $fuente->id, 'trazador_id' => $trazador->id, 'asignado' => 1, 'comprometido' => 1, 'obligado' => 1, 'pagado' => 0]);

        $this->actingAs($admin)->from(route('intelligence.reporte-mensual.techos.create-manual', [$seguimiento, $dependencia, $proyecto]))
            ->delete(route('intelligence.reporte-mensual.techos.destroy', $techo), ['motivo' => 'Intento de retirar una fuente utilizada en el reporte.'])
            ->assertSessionHasErrors('techo');

        $this->assertNotNull(Techo::query()->find($techo->id));
    }

    public function test_usuario_sectorial_no_puede_administrar_fuentes_y_un_corte_cerrado_bloquea_el_retiro(): void
    {
        [$admin, $dependencia, $seguimiento, $proyecto, $fuente, $techo] = $this->escenarioGestionTecho();
        $usuarioSector = User::factory()->create(['role' => UserRole::Member]);
        $usuarioSector->dependencias()->attach($dependencia);
        $url = route('intelligence.reporte-mensual.techos.create-manual', [$seguimiento, $dependencia, $proyecto]);

        $this->actingAs($usuarioSector)->get($url)->assertForbidden();
        $this->delete(route('intelligence.reporte-mensual.techos.destroy', $techo), ['motivo' => 'No debe tener autorización para retirar esta fuente.'])->assertForbidden();

        $seguimiento->update(['estado' => 'cerrado']);
        $this->actingAs($admin)->delete(route('intelligence.reporte-mensual.techos.destroy', $techo), ['motivo' => 'No debe modificarse un corte que ya está cerrado.'])->assertForbidden();
    }

    /**
     * @return array{User, Dependencia, Seguimiento, MetaProducto}
     */
    private function escenarioConAvance(float $avance, float $programadoActividad): array
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $dependencia = Dependencia::factory()->create();
        $seguimiento = Seguimiento::factory()->create([
            'vigencia' => 2026,
            'mes' => 8,
            'created_by' => $admin->id,
        ]);
        $proyecto = Proyecto::factory()->create();
        $dependencia->proyectos()->attach($proyecto);
        $meta = MetaProducto::factory()->create(['dependencia_id' => $dependencia->id]);
        $proyecto->metasProducto()->attach($meta);
        $actividad = Actividad::factory()->create([
            'proyecto_id' => $proyecto->id,
            'dependencia_id' => $dependencia->id,
            'meta_producto_id' => $meta->id,
            'cantidad_programada' => $programadoActividad,
        ]);
        $reporte = ReporteProyecto::query()->create([
            'seguimiento_id' => $seguimiento->id,
            'proyecto_id' => $proyecto->id,
            'dependencia_id' => $dependencia->id,
        ]);
        AvanceFisico::query()->create([
            'reporte_proyecto_id' => $reporte->id,
            'actividad_id' => $actividad->id,
            'reportado_fisico' => true,
            'cantidad' => $avance,
        ]);

        return [$admin, $dependencia, $seguimiento, $meta];
    }

    /** @return array{User, Dependencia, Seguimiento, Proyecto, FuenteFinanciacion, Techo} */
    private function escenarioGestionTecho(): array
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $dependencia = Dependencia::factory()->create();
        $seguimiento = Seguimiento::factory()->create(['vigencia' => 2026, 'mes' => 11, 'created_by' => $admin->id]);
        $proyecto = Proyecto::factory()->create();
        $dependencia->proyectos()->attach($proyecto);
        $fuente = FuenteFinanciacion::factory()->create(['codigo' => '20']);
        $techo = Techo::query()->withoutGlobalScopes()->create([
            'seguimiento_id' => $seguimiento->id,
            'proyecto_id' => $proyecto->id,
            'fuente_financiacion_id' => $fuente->id,
            'dependencia_id' => $dependencia->id,
            'valor_pasiva' => 1000,
            'valor_comprometido_manual' => 600,
            'valor_obligado_manual' => 400,
            'base' => 'manual',
        ]);

        return [$admin, $dependencia, $seguimiento, $proyecto, $fuente, $techo];
    }

    private function reportUrl(Dependencia $dependencia, Seguimiento $seguimiento): string
    {
        return Workspace::getUrl([
            'workspace' => 'seguimiento-dependencia-reportar',
            'record' => $dependencia->id,
            'seguimiento' => $seguimiento->id,
        ]);
    }
}
