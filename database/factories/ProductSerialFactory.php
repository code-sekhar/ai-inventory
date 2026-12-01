<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\StockLocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductSerial> */
class ProductSerialFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory()->serial(),
            'company_id' => fn (array $a) => Product::findOrFail($a['product_id'])->company_id,
            'branch_id' => fn (array $a) => Branch::factory()->create(['company_id' => $a['company_id']])->id,
            'location_id' => fn (array $a) => StockLocation::factory()->create(['company_id' => $a['company_id'], 'branch_id' => $a['branch_id']])->id,
            'number' => mb_strtoupper(fake()->unique()->bothify('SN-########??')), 'state' => 'in_stock', 'receipt_cost' => '1.00000000',
        ];
    }
}
