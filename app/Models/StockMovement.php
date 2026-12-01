<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = ['company_id', 'branch_id', 'location_id', 'product_id', 'document_id', 'line_id', 'serial_id', 'quantity_delta', 'value_delta', 'resulting_quantity', 'resulting_value', 'previous_serial', 'actor_id', 'actor_name', 'reverses_entry_id'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new \LogicException('Posted ledger entries are immutable.');
        });
        static::deleting(function (): void {
            throw new \LogicException('Posted ledger entries are immutable.');
        });
    }

    protected function casts(): array
    {
        return ['previous_serial' => 'array'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(StockDocument::class, 'document_id');
    }

    public function serial(): BelongsTo
    {
        return $this->belongsTo(ProductSerial::class, 'serial_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'location_id');
    }
}
