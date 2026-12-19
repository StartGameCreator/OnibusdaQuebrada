<?php

namespace Database\Factories;

use App\Domains\Identity\Models\Role;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'google_id' => (string) fake()->unique()->numerify('##################'),
            'email_verified_at' => now(),
            'requested_profile' => 'passenger',
            'status' => 'active',
            'remember_token' => Str::random(10),
        ];
    }

    public function withRole(string $slug): static
    {
        return $this->afterCreating(function (User $user) use ($slug) {
            $user->roles()->attach(Role::where('slug', $slug)->value('id'));
        });
    }
}
