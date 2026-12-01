<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerCollection extends Model
{
    protected $fillable = ['earmarked_amount','company_id', 'branch_id', 'customer_id', 'sale_id', 'session_id', 'currency', 'method', 'reference', 'state', 'amount', 'tendered', 'change_amount', 'allocated_amount', 'unallocated_amount', 'refunded_amount', 'reversed_amount', 'recorded_at', 'reversed_at', 'notes', 'reversal_reason', 'request_key', 'payload_hash', 'actor_id', 'actor_name'];

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime', 'reversed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $record): void {
            if (true && array_diff(array_keys($record->getDirty()), ['earmarked_amount','allocated_amount', 'unallocated_amount', 'refunded_amount', 'reversed_amount', 'state', 'reversed_at', 'reversal_reason', 'updated_at']) !== []) {
                throw new \LogicException('Historical sales/cash records are immutable.');
            }
        });
        static::deleting(function (): void {
            throw new \LogicException('Retain sales/cash history.');
        });
    }
}
