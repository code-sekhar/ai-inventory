<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesInvoice extends Model
{
    protected $fillable = ['service_job_id','company_id', 'branch_id', 'location_id', 'customer_id', 'cart_id', 'reference', 'currency', 'state', 'company_snapshot', 'branch_snapshot', 'customer_snapshot', 'location_name', 'notes', 'gross', 'line_discount', 'order_discount', 'total', 'collected_amount', 'credited_amount', 'outstanding', 'print_snapshot', 'posted_at', 'request_key', 'payload_hash', 'actor_id', 'actor_name'];

    protected function casts(): array
    {
        return ['company_snapshot' => 'array', 'branch_snapshot' => 'array', 'customer_snapshot' => 'array', 'print_snapshot' => 'array', 'posted_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SalesLine::class, 'sale_id');
    }

    protected static function booted(): void
    {
        static::updating(function (self $record): void {
            if (self::whereKey($record->id)->value('state') === 'posted' && array_diff(array_keys($record->getDirty()), ['collected_amount', 'credited_amount', 'outstanding', 'updated_at']) !== []) {
                throw new \LogicException('Historical sales/cash records are immutable.');
            }
        });
        static::deleting(function (): void {
            throw new \LogicException('Retain sales/cash history.');
        });
    }
}
