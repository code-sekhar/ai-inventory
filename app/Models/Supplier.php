<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use HasFactory;

    protected $fillable = ['company_id', 'code', 'name', 'contact_person', 'phone', 'email', 'address', 'tax_identifier', 'payment_terms', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
