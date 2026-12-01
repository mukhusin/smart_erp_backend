<?php

namespace Modules\Facilities\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Department;
use Illuminate\Database\Eloquent\Model;

class Room extends Model
{
    use BelongsToCompany;

    public const TYPES = ['ward' => 'Ward', 'theatre' => 'Theatre', 'clinic' => 'Clinic or consultation room', 'laboratory' => 'Laboratory', 'pharmacy' => 'Pharmacy',
        'office' => 'Office', 'meeting' => 'Meeting room or hall', 'store' => 'Store', 'kitchen' => 'Kitchen', 'toilet' => 'Toilet or washroom', 'plant' => 'Plant room', 'common' => 'Corridor or common area', 'other' => 'Other'];

    protected $table = 'facility_rooms';

    protected $fillable = ['company_id', 'facility_building_id', 'floor', 'code', 'name', 'type', 'department_id', 'capacity', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'capacity' => 'integer'];

    public function building()
    {
        return $this->belongsTo(Building::class, 'facility_building_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function label(): string
    {
        return trim(($this->code ? "{$this->code} " : '').$this->name.($this->floor !== null && $this->floor !== '' ? ", floor {$this->floor}" : ''));
    }
}
