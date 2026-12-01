<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SupplierAllocation extends Model
{
    use HasFactory;

    protected $fillable = ['company_id', 'supplier_payment_id', 'supplier_bill_id', 'branch_id', 'supplier_id', 'currency', 'amount', 'request_key', 'payload_hash', 'actor_id', 'actor_name', 'reversed_at', 'reversed_by', 'reversal_reason'];

    protected static function booted(): void
    {
        static::updating(function (self $record): void {
            if (true && array_diff(array_keys($record->getDirty()), ['reversed_at', 'reversed_by', 'reversal_reason', 'updated_at']) !== []) {
                throw new \LogicException('Posted or confirmed records are immutable.');
            }
        });
        static::deleting(function (): void {
            throw new \LogicException('Retain purchasing history.');
        });
    }
}
