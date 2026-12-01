<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CustomerDevice extends Model
{
 protected $fillable=['company_id', 'customer_id', 'device_type', 'brand', 'model', 'serial'];
}
