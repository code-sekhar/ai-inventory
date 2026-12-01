<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlatformAuditLog extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = ['target_user_id', 'target_name', 'target_email', 'event', 'operator', 'reason', 'source', 'before_access', 'after_access'];

    protected function casts(): array
    {
        return ['before_access' => 'boolean', 'after_access' => 'boolean'];
    }
}
