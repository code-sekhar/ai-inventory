<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Category> */
class CategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(), 'name' => fake()->unique()->words(3, true),
            'name_key' => fn (array $attributes) => mb_strtolower($attributes['name']),
            'code' => mb_strtoupper(fake()->unique()->bothify('C-########??')), 'is_active' => true,
        ];
    }
}
