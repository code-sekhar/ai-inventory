<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\StockLocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockLocation>
 */
class StockLocationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'company_id' => fn (array $attributes) => Branch::findOrFail($attributes['branch_id'])->company_id,
            'name' => 'Stockroom',
            'code' => fake()->unique()->bothify('LOC-####??'),
            'is_active' => true,
        ];
    }
}
