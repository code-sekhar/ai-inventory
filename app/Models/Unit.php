<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Unit extends Model
{
    use HasFactory;

    protected $fillable = ['company_id', 'name', 'name_key', 'code', 'is_active', 'quantity_precision'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'quantity_precision' => 'integer'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
