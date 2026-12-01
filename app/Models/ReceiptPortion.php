<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceiptPortion extends Model
{
    use HasFactory;

    protected $fillable = ['company_id', 'document_id', 'line_id', 'purchase_order_id', 'serial_number', 'label', 'quantity', 'unit_cost'];

    public function document(): BelongsTo
    {
        return $this->belongsTo(StockDocument::class, 'document_id');
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new \LogicException('Receipt portions are immutable.');
        });
        static::deleting(function (): void {
            throw new \LogicException('Receipt portions retain billing history.');
        });
    }
}
