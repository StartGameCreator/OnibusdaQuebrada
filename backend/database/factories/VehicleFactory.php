<?php

namespace Database\Factories;

use App\Domains\Company\Models\Company;
use App\Domains\Fleet\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Vehicle> */
class VehicleFactory extends Factory
{
    protected $model = Vehicle::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'prefix' => fake()->unique()->numerify('#####'),
            'fleet_number' => fake()->unique()->numerify('F####'),
            'plate' => strtoupper(fake()->unique()->bothify('???#?##')),
            'capacity' => 80,
            'is_accessible' => true,
            'status' => Vehicle::STATUS_ACTIVE,
            'is_demo' => false,
        ];
    }
}
