<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ServiceDeposit extends Model
{
 protected $fillable=['company_id', 'branch_id', 'job_id', 'collection_id', 'amount', 'remaining', 'allocated', 'released', 'actor_id', 'actor_name'];
}
