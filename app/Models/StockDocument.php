<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class StockDocument extends Model
{
    use HasFactory;

    protected $fillable = ['service_consumption_id','service_part_return_id','sale_id', 'sales_return_id', 'purchase_order_id', 'company_id', 'branch_id', 'location_id', 'kind', 'state', 'reference', 'request_key', 'payload_hash', 'effective_date', 'reason', 'actor_id', 'actor_name', 'posted_by_id', 'posted_by_name', 'posted_at', 'reversed_at', 'reversal_of_id'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    protected static function booted(): void
    {
        static::updating(function (self $document): void {
            if (self::whereKey($document->id)->value('state') === 'posted' && array_diff(array_keys($document->getDirty()), ['reversed_at', 'updated_at']) !== []) {
                throw new \LogicException('Posted documents are immutable; create a reversal.');
            }
        });
        static::deleting(function (self $document): void {
            if (self::whereKey($document->id)->value('state') === 'posted') {
                throw new \LogicException('Posted documents cannot be deleted.');
            }
        });
    }

    protected function casts(): array
    {
        return ['effective_date' => 'date:Y-m-d', 'posted_at' => 'datetime', 'reversed_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockDocumentLine::class, 'document_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'location_id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(StockDocument::class, 'reversal_of_id');
    }
}
