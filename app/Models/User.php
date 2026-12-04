<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Models\InteligenciaGeografica\AnalisisArea;
use App\Models\Suelos\Adjunto;
use App\Models\Suelos\EstudioSuelos;
use App\Models\Suelos\EstudioValidacionHistorial;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'role', 'active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /** @var list<int>|null */
    private ?array $dependenciaIdsCache = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'active' => 'boolean',
        ];
    }

    public function meetings()
    {
        return $this->hasMany(Meeting::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isReviewer(): bool
    {
        return in_array($this->role, [UserRole::Reviewer, UserRole::Admin], true);
    }

    public function canApproveSpatialPublication(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::Manager, UserRole::ManagementSupport], true);
    }

    public function canAccessSpatialGovernance(): bool
    {
        return $this->isAdmin() || $this->canApproveSpatialPublication() || $this->role === UserRole::SiidManager;
    }

    public function canManageDashboards(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::Manager, UserRole::SiidManager], true);
    }

    public function canApproveDashboards(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::Manager], true);
    }

    public function canManageOpenDataSources(): bool
    {
        return $this->isAdmin() || $this->role === UserRole::SiidManager;
    }

    public function canAccessManagementGoals(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::Manager, UserRole::ManagementSupport, UserRole::OdsReviewer, UserRole::OdsValidator, UserRole::InvestmentReviewer, UserRole::InvestmentManager, UserRole::GoalTracking, UserRole::InformationReviewer], true);
    }

    public function canReviewOdsIndicators(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::Manager, UserRole::ManagementSupport, UserRole::SiidManager, UserRole::Reviewer, UserRole::OdsReviewer, UserRole::OdsValidator, UserRole::InvestmentReviewer, UserRole::InvestmentManager, UserRole::InformationReviewer], true);
    }

    public function canViewOdsRelations(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::Manager, UserRole::InvestmentReviewer, UserRole::InvestmentManager], true);
    }

    public function canAccessMetaResultadoConstruccion(): bool
    {
        return $this->canReviewOdsIndicators();
    }

    public function isDedicatedOdsReviewer(): bool
    {
        return in_array($this->role, [UserRole::OdsReviewer, UserRole::OdsValidator], true);
    }

    /**
     * Roles operativos de ODS sin facultad para administrar el reparto.
     * El enlace de información conserva su módulo PET y, adicionalmente,
     * actúa como Revisor ODS.
     */
    public function hasScopedOdsReviewRole(): bool
    {
        return in_array($this->role, [UserRole::OdsReviewer, UserRole::OdsValidator, UserRole::InformationReviewer], true);
    }

    public function mustSeeOnlyAssignedOdsReviews(): bool
    {
        return in_array($this->role, [UserRole::OdsReviewer, UserRole::InformationReviewer], true);
    }

    public function canConfirmOdsIndicatorRelations(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::Manager, UserRole::OdsValidator, UserRole::InvestmentReviewer], true);
    }

    public function canAccessPlatformAdministration(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::Manager], true);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'management' && $this->active;
    }

    public function canManageIntelligenceCatalogs(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::InvestmentReviewer, UserRole::InvestmentManager], true);
    }

    public function canEditInvestmentCatalogs(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::InvestmentReviewer, UserRole::InvestmentManager], true);
    }

    public function isInvestmentReviewer(): bool
    {
        return $this->role === UserRole::InvestmentReviewer;
    }

    public function isInvestmentAdmin(): bool
    {
        return $this->role === UserRole::InvestmentReviewer;
    }

    public function isInvestmentManager(): bool
    {
        return $this->role === UserRole::InvestmentManager;
    }

    public function isBankReviewer(): bool
    {
        return $this->role === UserRole::BankReviewer;
    }

    public function hasDedicatedBankRole(): bool
    {
        return $this->isBankReviewer() || $this->role === UserRole::BankFollowup;
    }

    public function veTodosLosBancos(): bool
    {
        return $this->isAdmin() || $this->isInvestmentManager();
    }

    public function puedeConsultarBancos(): bool
    {
        return $this->veTodosLosBancos() || $this->hasDedicatedBankRole();
    }

    public function puedeRevisarBancos(): bool
    {
        return $this->veTodosLosBancos() || $this->hasDedicatedBankRole();
    }

    public function puedeAdministrarEnlacesBanco(): bool
    {
        return $this->active && ($this->isAdmin() || $this->isInvestmentManager());
    }

    public function puedeAsignarCodigoRadicacion(): bool
    {
        return $this->isAdmin() || $this->isInvestmentManager();
    }

    public function isGoalTracking(): bool
    {
        return $this->role === UserRole::GoalTracking;
    }

    public function hasDedicatedInvestmentRole(): bool
    {
        return $this->isInvestmentAdmin() || $this->isInvestmentManager();
    }

    public function canManageFullPddStructure(): bool
    {
        return $this->isAdmin() || $this->isInvestmentAdmin() || $this->isInvestmentManager();
    }

    public function isInformationReviewer(): bool
    {
        return $this->role === UserRole::InformationReviewer;
    }

    public function isWebmaster(): bool
    {
        return $this->role === UserRole::Webmaster;
    }

    public function canViewSiidCatalog(): bool
    {
        return $this->isAdmin() || $this->role === UserRole::Manager || $this->role === UserRole::SiidManager || $this->isWebmaster();
    }

    public function canSynchronizeSiidCatalog(): bool
    {
        return $this->isAdmin() || $this->role === UserRole::Manager || $this->role === UserRole::SiidManager;
    }

    public function canManageSiidPublication(): bool
    {
        return $this->isAdmin() || $this->role === UserRole::Manager || $this->isWebmaster();
    }

    public function canManageGeographicPublication(): bool
    {
        return $this->isAdmin() || $this->role === UserRole::Manager || $this->isWebmaster();
    }

    public function canAccessTerritorialIndicators(): bool
    {
        return $this->isInformationReviewer() || $this->canCoordinateTerritorialIndicators();
    }

    public function canCoordinateTerritorialIndicators(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::Manager], true);
    }

    public function canReviewTerritorialIndicator(IndicadorTerritorial $indicador): bool
    {
        return $this->isInformationReviewer()
            && (
                (int) $indicador->asignado_a === (int) $this->id
                || $indicador->revisores()->whereKey($this->id)->exists()
            );
    }

    public function canEditTerritorialIndicator(IndicadorTerritorial $indicador): bool
    {
        return $this->canCoordinateTerritorialIndicators() || $this->canReviewTerritorialIndicator($indicador);
    }

    /**
     * Dependencias (sectores) a las que pertenece el usuario para el reporte mensual sectorial.
     */
    public function dependencias(): BelongsToMany
    {
        return $this->belongsToMany(Dependencia::class)->withTimestamps();
    }

    /**
     * Perfiles institucionales con alcance global sobre los sectores.
     */
    public function veTodosLosSectores(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::Manager, UserRole::ManagementSupport, UserRole::SiidManager, UserRole::Reviewer, UserRole::InvestmentManager], true);
    }

    /**
     * Perfiles que consultan el catálogo completo de proyectos sin ampliar
     * su alcance sobre pasivas, techos o reportes sectoriales.
     */
    public function veTodosLosProyectos(): bool
    {
        return $this->isAdmin() || $this->isInvestmentReviewer();
    }

    /**
     * Crea seguimientos, carga pasivas, ajusta techos, aprueba, devuelve y cierra cortes.
     */
    public function gestionaReporteSectorial(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::Manager, UserRole::SiidManager, UserRole::InvestmentReviewer, UserRole::InvestmentManager], true);
    }

    /**
     * @return list<int>
     */
    public function dependenciaIdsAsignadas(): array
    {
        return $this->dependenciaIdsCache ??= $this->dependencias()
            ->pluck('dependencias.id')
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    public function perteneceADependencia(int $dependenciaId): bool
    {
        return in_array($dependenciaId, $this->dependenciaIdsAsignadas(), true);
    }

    public function puedeAccederDependenciaSeguimiento(int $dependenciaId): bool
    {
        return ! $this->hasDedicatedBankRole() && ($this->veTodosLosSectores() || $this->perteneceADependencia($dependenciaId));
    }

    public function puedeRevisarDependenciaSeguimiento(int $dependenciaId): bool
    {
        return $this->gestionaReporteSectorial() && $this->puedeAccederDependenciaSeguimiento($dependenciaId);
    }

    public function puedeCrearTechosManuales(int $dependenciaId): bool
    {
        return $this->isAdmin()
            || $this->isInvestmentManager()
            || ($this->isInvestmentAdmin() && $this->perteneceADependencia($dependenciaId));
    }

    public function olvidarDependenciasAsignadas(): void
    {
        $this->dependenciaIdsCache = null;
    }

    public function analisisAreas(): HasMany
    {
        return $this->hasMany(AnalisisArea::class);
    }

    public function estudiosSuelosCargados(): HasMany
    {
        return $this->hasMany(EstudioSuelos::class, 'cargado_por');
    }

    public function estudiosSuelosRevisados(): HasMany
    {
        return $this->hasMany(EstudioSuelos::class, 'revisado_por');
    }

    public function adjuntosSuelos(): HasMany
    {
        return $this->hasMany(Adjunto::class, 'cargado_por');
    }

    public function historialValidacionSuelos(): HasMany
    {
        return $this->hasMany(EstudioValidacionHistorial::class);
    }
}
