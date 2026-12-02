<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerAllocation extends Model
{
    protected $fillable = ['service_deposit_id', 'company_id', 'branch_id', 'collection_id', 'sale_id', 'amount', 'reversed_amount', 'request_key', 'payload_hash', 'actor_id', 'actor_name'];

    protected static function booted(): void
    {
        static::updating(function (self $record): void {
            if (true && array_diff(array_keys($record->getDirty()), ['reversed_amount', 'updated_at']) !== []) {
                throw new \LogicException('Historical sales/cash records are immutable.');
            }
        });
        static::deleting(function (): void {
            throw new \LogicException('Retain sales/cash history.');
        });
    }
}
