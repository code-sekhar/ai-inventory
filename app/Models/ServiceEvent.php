<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ServiceEvent extends Model
{
 protected $fillable=['company_id', 'branch_id', 'job_id', 'request_key', 'payload_hash', 'action', 'reason', 'visibility', 'data', 'actor_id', 'actor_name'];
 protected function casts(): array {return ['data' => 'array'];}
 protected static function booted():void {static::updating(function():void {throw new \LogicException('Service history is immutable.');});static::deleting(function():void {throw new \LogicException('Retain service history.');});}
}
