<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PosCart extends Model
{
    protected $fillable = ['company_id', 'branch_id', 'location_id', 'owner_id', 'name', 'state', 'version', 'payload', 'request_key', 'payload_hash'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'version' => 'integer'];
    }
}
