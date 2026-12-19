<?php

namespace Database\Factories;

use App\Domains\Company\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Company> */
class CompanyFactory extends Factory
{
    protected $model = Company::class;

    public function definition(): array
    {
        $name = fake()->company();

        return [
            'legal_name' => $name.' Ltda',
            'trade_name' => $name,
            'cnpj' => fake()->unique()->numerify('##############'),
            'operational_status' => 'active',
            'is_demo' => false,
        ];
    }
}
