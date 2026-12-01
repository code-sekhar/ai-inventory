<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<SupplierPayment> */
class SupplierPaymentFactory extends Factory
{
    public function definition(): array
    {
        return ['supplier_id' => Supplier::factory(), 'company_id' => fn (array $a) => Supplier::findOrFail($a['supplier_id'])->company_id, 'branch_id' => fn (array $a) => Branch::factory()->create(['company_id' => $a['company_id']])->id, 'supplier_name' => 'Fixture supplier', 'currency' => 'INR', 'payment_date' => now()->toDateString(), 'amount' => '10.00', 'method' => 'cash', 'reference' => 'Fixture manual payment', 'state' => 'draft', 'request_key' => Str::uuid()->toString(), 'payload_hash' => hash('sha256', 'fixture'), 'actor_name' => 'Fixture operator'];
    }
}
