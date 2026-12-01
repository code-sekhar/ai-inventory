<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'email', 'phone', 'address', 'currency', 'timezone'];

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }
}
