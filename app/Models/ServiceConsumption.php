<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ServiceConsumption extends Model
{
 protected $fillable=['company_id', 'branch_id', 'job_id', 'reservation_id', 'product_id', 'location_id', 'document_id', 'quantity', 'value', 'returned_quantity', 'returned_value', 'installed', 'serials', 'actor_id', 'actor_name'];
 protected function casts(): array {return ['installed' => 'boolean', 'serials' => 'array'];}
}
