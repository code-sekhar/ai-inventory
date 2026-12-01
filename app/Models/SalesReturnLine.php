<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesReturnLine extends Model
{
    protected $fillable = ['company_id', 'return_id', 'sale_line_id', 'quantity', 'credit', 'restock_value', 'disposition', 'serials'];

    protected function casts(): array
    {
        return ['serials' => 'array'];
    }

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
