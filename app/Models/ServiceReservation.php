<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ServiceReservation extends Model
{
 protected $fillable=['company_id', 'branch_id', 'job_id', 'product_id', 'location_id', 'serial_id', 'quantity', 'remaining', 'state', 'actor_id', 'actor_name'];
}
