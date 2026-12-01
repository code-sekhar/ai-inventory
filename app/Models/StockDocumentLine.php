<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockDocumentLine extends Model
{
    use HasFactory;

    protected $fillable = ['sale_line_id', 'sales_return_line_id', 'return_value', 'purchase_order_line_id', 'company_id', 'document_id', 'product_id', 'unit_id', 'product_type', 'quantity', 'unit_cost', 'before_quantity', 'after_quantity', 'before_value', 'after_value', 'value_change', 'serials', 'restore_reversed_serials', 'previous_line_id'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    protected static function booted(): void
    {
        $protect = function (self $line): void {
            if (StockDocument::whereKey($line->getOriginal('document_id'))->value('state') === 'posted') {
                throw new \LogicException('Posted document lines are immutable.');
            }
        };
        static::updating($protect);
        static::deleting($protect);
    }

    protected function casts(): array
    {
        return ['serials' => 'array', 'restore_reversed_serials' => 'boolean'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(StockDocument::class, 'document_id');
    }
}
