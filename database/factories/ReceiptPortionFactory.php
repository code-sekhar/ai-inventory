<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\ReceiptPortion;
use App\Models\StockDocument;
use App\Models\StockDocumentLine;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ReceiptPortion> */
class ReceiptPortionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'purchase_order_id' => fn (array $a) => PurchaseOrder::factory()->create(['company_id' => $a['company_id'], 'supplier_id' => Supplier::factory()->create(['company_id' => $a['company_id']])->id])->id,
            'document_id' => function (array $a): int {
                $o = PurchaseOrder::findOrFail($a['purchase_order_id']);

                return StockDocument::factory()->create(['company_id' => $a['company_id'], 'branch_id' => $o->branch_id, 'location_id' => $o->location_id, 'kind' => 'purchase', 'purchase_order_id' => $o->id])->id;
            },
            'line_id' => function (array $a): int {
                $l = PurchaseOrderLine::factory()->create(['company_id' => $a['company_id'], 'purchase_order_id' => $a['purchase_order_id']]);

                return StockDocumentLine::factory()->create(['company_id' => $a['company_id'], 'document_id' => $a['document_id'], 'purchase_order_line_id' => $l->id, 'product_id' => $l->product_id, 'unit_id' => $l->unit_id])->id;
            },
            'label' => 'Fixture receipt portion', 'quantity' => '1.000000', 'unit_cost' => '2.00000000',
        ];
    }
}
