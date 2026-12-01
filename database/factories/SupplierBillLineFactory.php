<?php

namespace Database\Factories;

use App\Models\ReceiptPortion;
use App\Models\SupplierBill;
use App\Models\SupplierBillLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SupplierBillLine> */
class SupplierBillLineFactory extends Factory
{
    public function definition(): array
    {
        return ['supplier_bill_id' => SupplierBill::factory(), 'company_id' => fn (array $a) => SupplierBill::findOrFail($a['supplier_bill_id'])->company_id, 'receipt_portion_id' => fn (array $a) => ReceiptPortion::factory()->create(['company_id' => $a['company_id'], 'purchase_order_id' => SupplierBill::findOrFail($a['supplier_bill_id'])->purchase_order_id])->id, 'quantity' => '1.000000', 'unit_cost' => '2.00000000', 'amount' => '2.00'];
    }
}
