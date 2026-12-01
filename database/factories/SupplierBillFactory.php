<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\PurchaseOrder;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Models\SupplierBill;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<SupplierBill> */
class SupplierBillFactory extends Factory
{
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory(),
            'company_id' => fn (array $a) => Supplier::findOrFail($a['supplier_id'])->company_id,
            'branch_id' => fn (array $a) => Branch::factory()->create(['company_id' => $a['company_id']])->id,
            'purchase_order_id' => fn (array $a) => PurchaseOrder::factory()->create(['company_id' => $a['company_id'], 'supplier_id' => $a['supplier_id'], 'branch_id' => $a['branch_id'], 'location_id' => StockLocation::factory()->create(['company_id' => $a['company_id'], 'branch_id' => $a['branch_id']])->id])->id,
            'supplier_name' => 'Fixture supplier', 'currency' => 'INR', 'reference' => 'BILL-'.Str::ulid(), 'reference_key' => fn (array $a) => $a['reference'], 'invoice_date' => now()->toDateString(), 'due_date' => now()->addDays(30)->toDateString(), 'state' => 'draft', 'total' => '10.00', 'request_key' => Str::uuid()->toString(), 'payload_hash' => hash('sha256', 'fixture'), 'actor_name' => 'Fixture operator',
        ];
    }
}
