<?php

namespace Database\Seeders;

use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\Role;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Seeder;

/**
 * Pré-cadastra o superadministrador pelo e-mail em ONIBUS_SUPERADMIN_EMAIL.
 * O acesso acontece pelo login Google com esse mesmo e-mail (nenhuma senha é criada).
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('onibus.superadmin_email');
        if (! $email) {
            $this->command?->warn('ONIBUS_SUPERADMIN_EMAIL não definido — superadmin não criado.');

            return;
        }

        $user = User::firstOrCreate(['email' => strtolower($email)], ['name' => 'Superadministrador']);
        $user->roles()->syncWithoutDetaching([Role::where('slug', RoleSlug::SuperAdmin->value)->value('id')]);
    }
}
