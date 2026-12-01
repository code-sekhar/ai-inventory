<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use HasFactory;

    protected $fillable = ['company_id', 'supplier_id', 'branch_id', 'location_id', 'reference', 'supplier_name', 'supplier_snapshot', 'currency', 'order_date', 'expected_date', 'notes', 'state', 'version', 'total', 'confirmed_at', 'closed_at', 'close_reason', 'request_key', 'payload_hash', 'actor_id', 'actor_name'];

    protected function casts(): array
    {
        return ['supplier_snapshot' => 'array', 'order_date' => 'date:Y-m-d', 'expected_date' => 'date:Y-m-d', 'version' => 'integer'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class, 'purchase_order_id');
    }

    protected static function booted(): void
    {
        static::updating(function (self $record): void {
            $original = self::whereKey($record->id)->value('state');
            if ($original !== 'draft' && array_diff(array_keys($record->getDirty()), ['state', 'closed_at', 'close_reason', 'updated_at']) !== []) {
                throw new \LogicException('Posted or confirmed records are immutable.');
            }
        });
        static::deleting(function (): void {
            throw new \LogicException('Retain purchasing history.');
        });
    }
}
