<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PurchaseOrderLine> */
class PurchaseOrderLineFactory extends Factory
{
    public function definition(): array
    {
        return ['purchase_order_id' => PurchaseOrder::factory(), 'company_id' => fn (array $a) => PurchaseOrder::findOrFail($a['purchase_order_id'])->company_id, 'product_id' => fn (array $a) => Product::factory()->create(['company_id' => $a['company_id']])->id, 'unit_id' => fn (array $a) => Product::findOrFail($a['product_id'])->unit_id, 'product_type' => 'stock', 'product_name' => 'Fixture stock', 'sku' => 'FIXTURE', 'unit_code' => 'PCS', 'quantity' => '10.000000', 'received_quantity' => '0.000000', 'unit_cost' => '2.00000000', 'amount' => '20.00'];
    }
}
