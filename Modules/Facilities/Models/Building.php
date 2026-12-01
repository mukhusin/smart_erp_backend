<?php

namespace Modules\Facilities\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Modules\Assets\Models\Asset;

class Building extends Model
{
    use BelongsToCompany;

    protected $table = 'facility_buildings';

    protected $fillable = ['company_id', 'facility_site_id', 'code', 'name', 'asset_id', 'floors', 'year_built', 'notes', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'floors' => 'integer', 'year_built' => 'integer'];

    public function site()
    {
        return $this->belongsTo(Site::class, 'facility_site_id');
    }

    public function asset()
    {
        return $this->belongsTo(Asset::class);
    }

    public function rooms()
    {
        return $this->hasMany(Room::class, 'facility_building_id')->orderBy('floor')->orderBy('name');
    }

    public function label(): string
    {
        return trim(($this->code ? "{$this->code} " : '').$this->name);
    }
}
