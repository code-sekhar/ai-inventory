<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SupplierPayment extends Model
{
    use HasFactory;

    protected $fillable = ['company_id', 'supplier_id', 'branch_id', 'supplier_name', 'currency', 'payment_date', 'amount', 'method', 'reference', 'notes', 'state', 'posted_at', 'voided_at', 'void_reason', 'request_key', 'payload_hash', 'actor_id', 'actor_name'];

    protected function casts(): array
    {
        return ['payment_date' => 'date:Y-m-d'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $record): void {
            $original = self::whereKey($record->id)->value('state');
            if ($original !== 'draft' && array_diff(array_keys($record->getDirty()), ['state', 'voided_at', 'void_reason', 'updated_at']) !== []) {
                throw new \LogicException('Posted or confirmed records are immutable.');
            }
        });
        static::deleting(function (): void {
            throw new \LogicException('Retain purchasing history.');
        });
    }
}
