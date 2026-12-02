<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceJob extends Model
{
    protected $fillable = ['company_id', 'branch_id', 'location_id', 'customer_id', 'device_id', 'parent_id', 'invoice_id', 'estimate_id', 'reference', 'version', 'status', 'technician_id', 'technician_name', 'intake_snapshot', 'complaint', 'condition', 'accessories', 'customer_supplied_parts', 'acknowledgement', 'expected_date', 'qc', 'delivery', 'warranty_start', 'warranty_days', 'warranty_terms', 'delivered_at', 'actor_id', 'actor_name'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'intake_snapshot' => 'array', 'qc' => 'array', 'delivery' => 'array', 'expected_date' => 'date:Y-m-d', 'warranty_start' => 'date:Y-m-d', 'delivered_at' => 'datetime', 'warranty_days' => 'integer'];
    }
}
