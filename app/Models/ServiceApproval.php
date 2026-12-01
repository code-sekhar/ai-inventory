<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ServiceApproval extends Model
{
 protected $fillable=['company_id', 'branch_id', 'job_id', 'estimate_id', 'approved', 'channel', 'customer_name', 'note', 'recorded_at', 'actor_id', 'actor_name'];
 protected function casts(): array {return ['approved' => 'boolean', 'recorded_at' => 'datetime'];}
 protected static function booted():void {static::updating(function():void {throw new \LogicException('Service history is immutable.');});static::deleting(function():void {throw new \LogicException('Retain service history.');});}
}
