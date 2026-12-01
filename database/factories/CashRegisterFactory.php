<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CashRegister>
 */
class CashRegisterFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'code' => 'REG-'.Str::upper(Str::random(10)),
            'name' => fake()->word(),
            'is_active' => true,
            'branch_id' => fn (array $attributes) => Branch::factory()->create(['company_id' => $attributes['company_id']])->id,
        ];
    }
}
