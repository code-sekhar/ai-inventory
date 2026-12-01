<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CollectionAllocationReversal extends Model
{
    protected $fillable = ['company_id', 'branch_id', 'allocation_id', 'return_id', 'amount', 'reason', 'request_key', 'payload_hash', 'actor_id', 'actor_name'];

    protected static function booted(): void
    {
        static::updating(function (self $record): void {
            if (true && array_diff(array_keys($record->getDirty()), []) !== []) {
                throw new \LogicException('Historical sales/cash records are immutable.');
            }
        });
        static::deleting(function (): void {
            throw new \LogicException('Retain sales/cash history.');
        });
    }
}
