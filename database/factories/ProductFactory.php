<?php

namespace Database\Factories;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(), 'name' => fake()->words(3, true),
            'sku' => mb_strtoupper(fake()->unique()->bothify('SKU-########??')), 'barcode' => null, 'type' => 'stock',
            'category_id' => fn (array $a) => Category::factory()->create(['company_id' => $a['company_id']])->id,
            'brand_id' => fn (array $a) => Brand::factory()->create(['company_id' => $a['company_id']])->id,
            'unit_id' => fn (array $a) => Unit::factory()->create(['company_id' => $a['company_id']])->id,
            'selling_price' => '25.00', 'default_receipt_cost' => null, 'low_stock_threshold' => '0.000000', 'is_active' => true,
        ];
    }

    public function serial(): static
    {
        return $this->state(fn (array $a) => ['type' => 'serial', 'unit_id' => Unit::factory()->create(['company_id' => $a['company_id'], 'quantity_precision' => 0])->id]);
    }

    public function service(): static
    {
        return $this->state(fn () => ['type' => 'service']);
    }
}
