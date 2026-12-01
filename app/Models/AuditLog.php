<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class AuditLog extends Model
{
    use HasFactory;

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    protected $fillable = ['company_id', 'actor_id', 'event', 'subject', 'changes'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    public function scopeForBranchAccess(Builder $query, Collection $branchIds): Builder
    {
        return $query->where(fn ($q) => $q->where(fn ($events) => $events->where('event', 'not like', 'inventory.%')->where('event', 'not like', 'purchasing.%'))->orWhere('event', 'purchasing.supplier.saved')->orWhereIn('changes->branch_id', $branchIds->all()));
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
