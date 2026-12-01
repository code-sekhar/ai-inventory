<?php

namespace Database\Factories;

use App\Models\StockDocument;
use App\Models\StockLocation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<StockDocument> */
class StockDocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'location_id' => StockLocation::factory(),
            'company_id' => fn (array $a) => StockLocation::findOrFail($a['location_id'])->company_id,
            'branch_id' => fn (array $a) => StockLocation::findOrFail($a['location_id'])->branch_id,
            'kind' => 'positive', 'state' => 'draft', 'reference' => 'FIX-'.Str::ulid(), 'request_key' => Str::uuid()->toString(),
            'payload_hash' => hash('sha256', 'fixture'), 'effective_date' => now()->toDateString(), 'reason' => 'Fixture draft',
            'actor_id' => User::factory(), 'actor_name' => 'Fixture actor',
        ];
    }
}
