<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RegisterSession extends Model
{
    protected $fillable = ['company_id', 'branch_id', 'register_id', 'cashier_id', 'cashier_name', 'currency', 'state', 'opening_float', 'expected_cash', 'closing_count', 'variance', 'opened_at', 'closed_at', 'closed_by', 'close_reason', 'request_key', 'payload_hash', 'actor_id', 'actor_name'];

    protected function casts(): array
    {
        return ['opened_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $record): void {
            if (self::whereKey($record->id)->value('state') === 'closed' && array_diff(array_keys($record->getDirty()), []) !== []) {
                throw new \LogicException('Historical sales/cash records are immutable.');
            }
        });
        static::deleting(function (): void {
            throw new \LogicException('Retain sales/cash history.');
        });
    }
}
