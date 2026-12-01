<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Supplier> */
class SupplierFactory extends Factory
{
    public function definition(): array
    {
        return ['company_id' => Company::factory(), 'code' => strtoupper(fake()->unique()->bothify('SUP-########')), 'name' => fake()->company(), 'is_active' => true];
    }
}
