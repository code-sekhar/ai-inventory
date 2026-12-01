<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierBillLine extends Model
{
    use HasFactory;

    protected $fillable = ['company_id', 'supplier_bill_id', 'receipt_portion_id', 'quantity', 'unit_cost', 'amount'];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(SupplierBill::class, 'supplier_bill_id');
    }

    public function portion(): BelongsTo
    {
        return $this->belongsTo(ReceiptPortion::class, 'receipt_portion_id');
    }

    protected static function booted(): void
    {
        $protect = function (self $line): void {
            if (SupplierBill::whereKey($line->getOriginal('supplier_bill_id'))->value('state') !== 'draft') {
                throw new \LogicException('Historical commercial lines are immutable.');
            }
        };
        static::updating($protect);
        static::deleting($protect);
    }
}
