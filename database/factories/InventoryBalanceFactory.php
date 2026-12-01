<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\StockLocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<InventoryBalance> */
class InventoryBalanceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'company_id' => fn (array $a) => Product::findOrFail($a['product_id'])->company_id,
            'branch_id' => fn (array $a) => Branch::factory()->create(['company_id' => $a['company_id']])->id,
            'location_id' => fn (array $a) => StockLocation::factory()->create(['company_id' => $a['company_id'], 'branch_id' => $a['branch_id']])->id,
            'quantity' => '0.000000', 'value' => '0.00000000',
        ];
    }
}
