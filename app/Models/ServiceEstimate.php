<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ServiceEstimate extends Model
{
 protected $fillable=['company_id', 'branch_id', 'job_id', 'version', 'lines', 'total', 'currency', 'actor_id', 'actor_name'];
 protected function casts(): array {return ['lines' => 'array', 'version' => 'integer'];}
 protected static function booted():void {static::updating(function():void {throw new \LogicException('Service history is immutable.');});static::deleting(function():void {throw new \LogicException('Retain service history.');});}
}
