<?php

namespace Modules\Facilities\Models;

use Illuminate\Database\Eloquent\Model;

class WorkOrderLine extends Model
{
    public const KINDS = ['parts' => 'Materials', 'labour' => 'Labour', 'other' => 'Other'];

    protected $table = 'facility_work_order_lines';

    protected $fillable = ['facility_work_order_id', 'kind', 'description', 'quantity', 'unit_cost', 'amount'];

    protected $casts = ['quantity' => 'float', 'unit_cost' => 'float', 'amount' => 'float'];
}
