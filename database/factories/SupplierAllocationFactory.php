<?php

namespace Database\Factories;

use App\Models\SupplierAllocation;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<SupplierAllocation> */
class SupplierAllocationFactory extends Factory
{
    public function definition(): array
    {
        return ['supplier_payment_id' => SupplierPayment::factory(), 'company_id' => fn (array $a) => SupplierPayment::findOrFail($a['supplier_payment_id'])->company_id, 'supplier_id' => fn (array $a) => SupplierPayment::findOrFail($a['supplier_payment_id'])->supplier_id, 'branch_id' => fn (array $a) => SupplierPayment::findOrFail($a['supplier_payment_id'])->branch_id, 'supplier_bill_id' => fn (array $a) => SupplierBill::factory()->create(['company_id' => $a['company_id'], 'supplier_id' => $a['supplier_id'], 'branch_id' => $a['branch_id']])->id, 'currency' => 'INR', 'amount' => '1.00', 'request_key' => Str::uuid()->toString(), 'payload_hash' => hash('sha256', 'fixture'), 'actor_name' => 'Fixture operator'];
    }
}
