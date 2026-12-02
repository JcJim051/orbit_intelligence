<?php

namespace App\Policies;

use App\Enums\BankRequestStatus;
use App\Models\BankRequest;
use App\Models\User;

class BankRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->puedeConsultarBancos();
    }

    public function view(User $user, BankRequest $bankRequest): bool
    {
        if (! $user->puedeConsultarBancos()) {
            return false;
        }

        if ($user->isInvestmentManager()) {
            return in_array($bankRequest->status, BankRequestStatus::estadosVisiblesParaGerencia(), true);
        }

        if ($user->veTodosLosBancos()) {
            return true;
        }

        return $bankRequest->dependencia_id !== null
            && $user->perteneceADependencia((int) $bankRequest->dependencia_id);
    }

    public function delete(User $user, BankRequest $bankRequest): bool
    {
        return $user->active && ($user->isAdmin() || ($user->isInvestmentManager() && $this->view($user, $bankRequest)));
    }

    public function deleteAny(User $user): bool
    {
        return $user->active && ($user->isAdmin() || $user->isInvestmentManager());
    }

    public function update(User $user, BankRequest $bankRequest): bool
    {
        return $user->puedeRevisarBancos() && $this->view($user, $bankRequest);
    }

    public function enviarAFirma(User $user, BankRequest $bankRequest): bool
    {
        return $user->active && $user->isBankReviewer() && $this->update($user, $bankRequest);
    }

    public function gestionarFirma(User $user, BankRequest $bankRequest): bool
    {
        return $user->active && $user->isInvestmentManager() && $this->update($user, $bankRequest);
    }
}
