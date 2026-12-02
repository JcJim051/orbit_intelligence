<?php

namespace Tests\Feature\Authorization;

use App\Enums\UserRole;
use App\Filament\Pages\Workspace;
use App\Models\Dependencia;
use App\Models\IndicadorProducto;
use App\Models\IndicadorResultado;
use App\Models\MetaProducto;
use App\Models\MetaResultado;
use App\Models\PddPilar;
use App\Models\Proyecto;
use App\Models\Seguimiento;
use App\Models\TipologiaInversion;
use App\Models\User;
use App\Policies\IntelligenceCatalogPolicy;
use App\Policies\ProyectoPolicy;
use App\Policies\SeguimientoPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class InvestmentReviewerAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_admin_investment_role_has_scoped_reporting_and_full_pdd_access(): void
    {
        $user = User::factory()->make(['role' => UserRole::InvestmentReviewer]);

        $this->assertSame('Admin-inversión', UserRole::InvestmentReviewer->label());
        $this->assertTrue($user->canAccessManagementGoals());
        $this->assertFalse($user->veTodosLosSectores());
        $this->assertTrue($user->veTodosLosProyectos());
        $this->assertTrue($user->gestionaReporteSectorial());
        $this->assertTrue($user->canManageFullPddStructure());
        $this->assertTrue($user->canAccessMetaResultadoConstruccion());
        $this->assertTrue($user->canConfirmOdsIndicatorRelations());
    }

    public function test_admin_investment_sees_projects_from_every_dependency(): void
    {
        $assigned = Dependencia::factory()->create(['nombre' => 'Dependencia asignada']);
        $other = Dependencia::factory()->create(['nombre' => 'Dependencia externa']);
        $user = User::factory()->create(['role' => UserRole::InvestmentReviewer]);
        $user->dependencias()->attach($assigned);
        $assignedProject = Proyecto::factory()->create(['nombre' => 'Proyecto asignado']);
        $assignedProject->dependencias()->attach($assigned);
        $otherProject = Proyecto::factory()->create(['nombre' => 'Proyecto de otra dependencia']);
        $otherProject->dependencias()->attach($other);

        $this->actingAs($user)
            ->get(Workspace::getUrl(['workspace' => 'metas-proyectos']))
            ->assertOk()
            ->assertSee('Proyecto asignado')
            ->assertSee('Proyecto de otra dependencia')
            ->assertSee($other->codigo);

        $this->actingAs($user)
            ->get(Workspace::getUrl(['workspace' => 'metas-proyecto', 'record' => $otherProject->id]))
            ->assertOk()
            ->assertSee('Proyecto de otra dependencia')
            ->assertSee($other->codigo);
    }

    public function test_role_can_fully_manage_pdd_catalogs(): void
    {
        $user = User::factory()->make(['role' => UserRole::InvestmentReviewer]);
        $admin = User::factory()->make(['role' => UserRole::Admin]);
        $policy = new IntelligenceCatalogPolicy;

        foreach ([
            [MetaProducto::class, new MetaProducto],
            [IndicadorProducto::class, new IndicadorProducto],
            [IndicadorResultado::class, new IndicadorResultado],
            [MetaResultado::class, new MetaResultado],
            [PddPilar::class, new PddPilar],
        ] as [$model, $record]) {
            $this->assertTrue($policy->create($user, $model));
            $this->assertTrue($policy->update($user, $record));
            $this->assertTrue($policy->delete($user, $record));
        }
        $this->assertTrue($policy->create($user, TipologiaInversion::class));
        $this->assertTrue($policy->update($user, new TipologiaInversion));
        $this->assertTrue($policy->delete($user, new TipologiaInversion));
        $this->assertTrue($policy->create($admin, TipologiaInversion::class));
    }

    public function test_role_can_fully_manage_projects(): void
    {
        $user = User::factory()->create(['role' => UserRole::InvestmentReviewer]);
        $policy = new ProyectoPolicy;
        $project = Proyecto::factory()->create();

        $this->assertTrue($policy->viewAny($user));
        $this->assertTrue($policy->create($user));
        $this->assertTrue($policy->update($user, $project));
        $this->assertTrue($policy->delete($user, $project));

        $this->actingAs($user)
            ->delete(route('intelligence.proyectos-metas.destroy', $project))
            ->assertRedirect(Workspace::getUrl(['workspace' => 'metas-proyectos']));

        $this->assertSoftDeleted($project);
    }

    public function test_reviewer_sees_create_and_edit_actions_in_meta_producto_catalog(): void
    {
        $user = User::factory()->create(['role' => UserRole::InvestmentReviewer]);
        $meta = MetaProducto::factory()->create();

        $this->assertSame(UserRole::InvestmentReviewer, $user->role);
        $this->assertTrue($user->canManageIntelligenceCatalogs());
        $this->assertInstanceOf(IntelligenceCatalogPolicy::class, Gate::getPolicyFor(MetaProducto::class));
        $this->assertTrue($user->can('create', [MetaProducto::class]));
        $this->assertTrue($user->can('create', MetaProducto::class));
        $this->assertTrue($user->can('update', $meta));

        $this->actingAs($user)
            ->followingRedirects()
            ->get(Workspace::getUrl(['workspace' => 'metas-producto']))
            ->assertOk()
            ->assertSee('Nuevo registro')
            ->assertSee('Editar');

        $this->actingAs($user)
            ->followingRedirects()
            ->get(route('intelligence.metas-producto.create'))
            ->assertOk()
            ->assertSee('Guardar');

        $this->actingAs($user)
            ->followingRedirects()
            ->get(route('intelligence.metas-producto.edit', $meta))
            ->assertOk()
            ->assertSee('Guardar')
            ->assertSee('Eliminar');

        $this->actingAs($user)
            ->followingRedirects()
            ->get(route('intelligence.metas-producto.show', $meta))
            ->assertOk()
            ->assertSee('Editar catálogo');
    }

    public function test_role_can_open_full_pdd_and_follow_up_catalogs(): void
    {
        $user = User::factory()->create(['role' => UserRole::InvestmentReviewer]);

        foreach ([
            route('intelligence.dependencias.create'),
            route('intelligence.reglas-pasiva.create'),
            route('intelligence.tipologias-inversion.create'),
        ] as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }

        $this->actingAs($user)
            ->get(Workspace::getUrl(['workspace' => 'plan-indicativo']))
            ->assertOk()
            ->assertSee('Guardar cambios');
    }

    public function test_role_has_full_follow_up_actions_only_for_assigned_dependencies(): void
    {
        $assigned = Dependencia::factory()->create();
        $other = Dependencia::factory()->create();
        $user = User::factory()->create(['role' => UserRole::InvestmentReviewer]);
        $user->dependencias()->attach($assigned);
        $seguimiento = Seguimiento::factory()->create();
        $policy = new SeguimientoPolicy;

        $this->assertTrue($policy->create($user));
        $this->assertTrue($policy->update($user, $seguimiento));
        $this->assertTrue($policy->cargarPasiva($user, $seguimiento));
        $this->assertTrue($policy->importarHistorico($user, $seguimiento));
        $this->assertTrue($policy->cerrar($user, $seguimiento));
        $this->assertTrue($user->puedeAccederDependenciaSeguimiento($assigned->id));
        $this->assertFalse($user->puedeAccederDependenciaSeguimiento($other->id));
    }
}
