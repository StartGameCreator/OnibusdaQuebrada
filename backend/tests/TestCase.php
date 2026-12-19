<?php

namespace Tests;

use App\Domains\Company\Models\Company;
use App\Domains\Company\Models\CompanyMember;
use App\Domains\Identity\Models\User;
use Database\Seeders\GeographySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServiceCalendarSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function seedBase(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, GeographySeeder::class, ServiceCalendarSeeder::class]);
    }

    /** Cria usuário com papel e vínculo aprovado na empresa. */
    protected function memberOf(Company $company, string $position, string $role, string $status = 'approved'): User
    {
        $user = User::factory()->withRole($role)->create();
        CompanyMember::create(['company_id' => $company->id, 'user_id' => $user->id, 'position' => $position, 'status' => $status]);

        return $user->fresh();
    }
}
