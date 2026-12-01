<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesReturn extends Model
{
    protected $fillable = ['company_id', 'branch_id', 'sale_id', 'customer_id', 'reference', 'currency', 'state', 'reason', 'total', 'receivable_applied', 'refundable_amount', 'refunded_amount', 'posted_at', 'request_key', 'payload_hash', 'actor_id', 'actor_name'];

    protected function casts(): array
    {
        return ['posted_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SalesReturnLine::class, 'return_id');
    }

    protected static function booted(): void
    {
        static::updating(function (self $record): void {
            if (self::whereKey($record->id)->value('state') === 'posted' && array_diff(array_keys($record->getDirty()), ['refunded_amount', 'updated_at']) !== []) {
                throw new \LogicException('Historical sales/cash records are immutable.');
            }
        });
        static::deleting(function (): void {
            throw new \LogicException('Retain sales/cash history.');
        });
    }
}
