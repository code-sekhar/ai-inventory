<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesLine extends Model
{
    protected $fillable = ['service_consumption_ids','company_id', 'sale_id', 'product_id', 'position', 'name', 'sku', 'product_type', 'unit_id', 'unit_code', 'quantity_precision', 'quantity', 'unit_price', 'gross', 'line_discount', 'order_discount', 'net', 'returned_credit', 'returned_quantity', 'restocked_quantity', 'issue_value', 'restocked_value', 'serials'];

    protected function casts(): array
    {
        return ['service_consumption_ids'=>'array','serials' => 'array', 'quantity_precision' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $record): void {
            if (SalesInvoice::whereKey($record->getOriginal('sale_id'))->value('state') === 'posted' && array_diff(array_keys($record->getDirty()), ['returned_quantity', 'returned_credit', 'restocked_quantity', 'restocked_value', 'updated_at']) !== []) {
                throw new \LogicException('Historical sales/cash records are immutable.');
            }
        });
        static::deleting(function (): void {
            throw new \LogicException('Retain sales/cash history.');
        });
    }
}
