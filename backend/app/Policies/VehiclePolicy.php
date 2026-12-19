<?php

namespace App\Policies;

use App\Domains\Company\Enums\MemberPosition;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Identity\Models\User;

class VehiclePolicy
{
    public function view(User $user, Vehicle $vehicle): bool
    {
        return $user->hasPermission('companies.manage') || $user->belongsToCompany($vehicle->company_id);
    }

    public function manage(User $user, int $companyId): bool
    {
        return $user->hasPermission('companies.manage')
            || $user->belongsToCompany($companyId, MemberPosition::managers());
    }

    public function update(User $user, Vehicle $vehicle): bool
    {
        return $this->manage($user, $vehicle->company_id);
    }
}
