<?php

namespace App\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Transit\Models\TransitLine;

/** Linhas e horários são dado público com procedência: só administração edita. */
class TransitLinePolicy
{
    public function create(User $user): bool
    {
        return $user->hasPermission('lines.manage');
    }

    public function update(User $user, TransitLine $line): bool
    {
        return $user->hasPermission('lines.manage');
    }

    public function validate(User $user): bool
    {
        return $user->hasPermission('lines.manage');
    }
}
