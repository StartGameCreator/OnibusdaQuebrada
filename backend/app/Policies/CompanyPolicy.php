<?php

namespace App\Policies;

use App\Domains\Company\Enums\MemberPosition;
use App\Domains\Company\Models\Company;
use App\Domains\Identity\Models\User;

/**
 * Isolamento lógico: fora dos administradores globais/regionais, só membros aprovados
 * da própria empresa enxergam dados privados dela.
 */
class CompanyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('companies.manage') || $user->approvedCompanyIds(MemberPosition::managers()) !== [];
    }

    public function view(User $user, Company $company): bool
    {
        return $user->hasPermission('companies.manage')
            || $user->belongsToCompany($company, [...MemberPosition::managers(), MemberPosition::Inspector->value]);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('companies.manage');
    }

    public function update(User $user, Company $company): bool
    {
        return $user->hasPermission('companies.manage')
            || $user->belongsToCompany($company, [MemberPosition::Owner->value]);
    }

    public function manageMembers(User $user, Company $company): bool
    {
        return $user->hasPermission('companies.manage')
            || $user->belongsToCompany($company, MemberPosition::managers());
    }

    public function monitorFleet(User $user, Company $company): bool
    {
        return $this->view($user, $company);
    }
}
