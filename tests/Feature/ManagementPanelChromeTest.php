<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ManagementPanelChromeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_gestion_uses_the_institutional_frame(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->get('/gestion')
            ->assertOk()
            ->assertSee('Ir al portal GOV.CO', false)
            ->assertSee('Departamento Administrativo de Planeación', false)
            ->assertSee('logo_blanco.png', false);
    }

    #[TestWith(['admin'])]
    #[TestWith(['investment_manager'])]
    #[TestWith(['bank_reviewer'])]
    public function test_banks_navigation_group_has_a_collapse_control(string $role): void
    {
        $user = User::factory()->create(['role' => UserRole::from($role)]);
        $response = $this->actingAs($user)->get('/gestion/solicitudes-banco')->assertOk();

        $matched = preg_match('/<li\b[^>]*data-group-label="Bancos de proyectos"[^>]*>/s', $response->getContent(), $group);
        $this->assertSame(1, $matched);
        $this->assertStringContainsString('fi-collapsible', $group[0]);
    }

    public function test_login_uses_the_institutional_frame(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Ir al portal GOV.CO', false)
            ->assertSee('Departamento Administrativo de Planeación', false)
            ->assertSee('Gobernación del Meta', false);
    }
}
