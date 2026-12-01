<?php

namespace Modules\Facilities\Models;

use App\Models\CompanyBranch;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Site extends Model
{
    use BelongsToCompany;

    protected $table = 'facility_sites';

    protected $fillable = ['company_id', 'company_branch_id', 'name', 'address', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function branch()
    {
        return $this->belongsTo(CompanyBranch::class, 'company_branch_id');
    }

    public function buildings()
    {
        return $this->hasMany(Building::class, 'facility_site_id')->orderBy('name');
    }
}
