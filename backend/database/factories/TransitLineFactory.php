<?php

namespace Database\Factories;

use App\Domains\Company\Models\Company;
use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Models\TransitLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TransitLine> — somente para testes automatizados */
class TransitLineFactory extends Factory
{
    protected $model = TransitLine::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'code' => 'T'.fake()->unique()->numerify('###'),
            'name' => 'Linha de teste '.fake()->word(),
            'service_type' => 'urban',
            'is_active' => true,
            'source' => 'test',
            'validation_status' => 'validated',
            'is_demo' => false,
        ];
    }

    public function withVariants(): static
    {
        return $this->afterCreating(function (TransitLine $line) {
            foreach ([0, 1] as $d) {
                LineVariant::create([
                    'transit_line_id' => $line->id,
                    'direction' => $d,
                    'origin' => $d ? 'B' : 'A',
                    'destination' => $d ? 'A' : 'B',
                    'headsign' => $d ? 'Volta' : 'Ida',
                ]);
            }
        });
    }
}
