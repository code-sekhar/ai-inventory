<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\PurchaseOrder;
use App\Models\StockLocation;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<PurchaseOrder> */
class PurchaseOrderFactory extends Factory
{
    public function definition(): array
    {
        return ['supplier_id' => Supplier::factory(), 'company_id' => fn (array $a) => Supplier::findOrFail($a['supplier_id'])->company_id, 'location_id' => fn (array $a) => StockLocation::factory()->create(['company_id' => $a['company_id'], 'branch_id' => Branch::factory()->create(['company_id' => $a['company_id']])->id])->id, 'branch_id' => fn (array $a) => StockLocation::findOrFail($a['location_id'])->branch_id, 'reference' => 'PO-'.Str::ulid(), 'supplier_name' => 'Fixture supplier', 'supplier_snapshot' => [], 'currency' => 'INR', 'order_date' => now()->toDateString(), 'state' => 'draft', 'version' => 1, 'total' => '0.00', 'request_key' => Str::uuid()->toString(), 'payload_hash' => hash('sha256', 'fixture'), 'actor_name' => 'Fixture operator'];
    }
}
