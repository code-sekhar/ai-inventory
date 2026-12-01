<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RefundFunding extends Model
{
    protected $fillable = ['company_id', 'refund_id', 'collection_id', 'amount'];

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
