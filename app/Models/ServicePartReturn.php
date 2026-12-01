<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ServicePartReturn extends Model
{
 protected $fillable=['company_id', 'branch_id', 'job_id', 'consumption_id', 'document_id', 'quantity', 'value', 'serials', 'reason', 'actor_id', 'actor_name'];
 protected function casts(): array {return ['serials' => 'array'];}
 protected static function booted():void {static::updating(function():void {throw new \LogicException('Service history is immutable.');});static::deleting(function():void {throw new \LogicException('Retain service history.');});}
}
