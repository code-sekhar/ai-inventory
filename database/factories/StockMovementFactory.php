<?php

namespace Database\Factories;

use App\Models\StockDocument;
use App\Models\StockDocumentLine;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StockMovement> */
class StockMovementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'line_id' => StockDocumentLine::factory(),
            'document_id' => fn (array $a) => StockDocumentLine::findOrFail($a['line_id'])->document_id,
            'company_id' => fn (array $a) => StockDocument::findOrFail($a['document_id'])->company_id,
            'product_id' => fn (array $a) => StockDocumentLine::findOrFail($a['line_id'])->product_id,
            'location_id' => fn (array $a) => StockDocument::findOrFail($a['document_id'])->location_id,
            'branch_id' => fn (array $a) => StockDocument::findOrFail($a['document_id'])->branch_id,
            'quantity_delta' => '1.000000', 'value_delta' => '1.00000000', 'resulting_quantity' => '1.000000', 'resulting_value' => '1.00000000',
            'actor_name' => 'Fixture actor',
        ];
    }
}
