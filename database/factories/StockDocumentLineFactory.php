<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\StockDocument;
use App\Models\StockDocumentLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StockDocumentLine> */
class StockDocumentLineFactory extends Factory
{
    public function definition(): array
    {
        return [
            'document_id' => StockDocument::factory(),
            'company_id' => fn (array $a) => StockDocument::findOrFail($a['document_id'])->company_id,
            'product_id' => fn (array $a) => Product::factory()->create(['company_id' => $a['company_id']])->id,
            'unit_id' => fn (array $a) => Product::findOrFail($a['product_id'])->unit_id,
            'product_type' => fn (array $a) => Product::findOrFail($a['product_id'])->type,
            'quantity' => '1.000000', 'unit_cost' => '1.00000000', 'serials' => [],
        ];
    }
}
