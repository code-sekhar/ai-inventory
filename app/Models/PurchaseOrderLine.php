<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderLine extends Model
{
    use HasFactory;

    protected $fillable = ['company_id', 'purchase_order_id', 'product_id', 'unit_id', 'product_type', 'product_name', 'sku', 'unit_code', 'quantity', 'received_quantity', 'unit_cost', 'amount'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    protected static function booted(): void
    {
        $protect = function (self $line): void {
            if (PurchaseOrder::whereKey($line->getOriginal('purchase_order_id'))->value('state') !== 'draft') {
                throw new \LogicException('Historical commercial lines are immutable.');
            }
        };
        static::updating($protect);
        static::deleting($protect);
    }
}
