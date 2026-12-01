<?php

namespace Modules\Facilities\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Modules\Assets\Models\Asset;
use Modules\Inventory\Models\StoreRequisition;
use Modules\Procurement\Models\PurchaseRequisition;
use Modules\Procurement\Models\Supplier;
use Modules\Workflow\Models\WorkflowInstance;

class WorkOrder extends Model
{
    use Auditable, BelongsToCompany;

    public const CATEGORIES = ['electrical' => 'Electrical', 'plumbing' => 'Plumbing and water', 'hvac' => 'Air conditioning and ventilation', 'civil' => 'Building, roof and painting',
        'carpentry' => 'Doors, windows and furniture', 'medical_equipment' => 'Medical equipment (biomedical)', 'cleaning' => 'Cleaning and pest control', 'security' => 'Security and locks',
        'grounds' => 'Grounds and gardens', 'other' => 'Other'];

    /** Priority => [label, hours to fix]. */
    public const PRIORITIES = ['urgent' => ['Urgent', 4], 'high' => ['High', 24], 'normal' => ['Normal', 72], 'low' => ['Low', 168]];

    public const STATUS_LABELS = ['open' => 'Reported', 'assigned' => 'Assigned', 'in_progress' => 'Being worked on', 'costing' => 'Cost waiting for approval',
        'done' => 'Fixed, waiting for confirmation', 'closed' => 'Closed', 'cancelled' => 'Cancelled'];

    public const OPEN = ['open', 'assigned', 'in_progress', 'costing'];

    protected $table = 'facility_work_orders';

    protected $fillable = ['company_id', 'number', 'facility_building_id', 'facility_room_id', 'asset_id', 'location', 'category', 'priority', 'title', 'description', 'photos', 'status',
        'department_id', 'due_at', 'assigned_to', 'assigned_at', 'started_at', 'supplier_id', 'findings', 'estimate', 'budget_item_id', 'purchase_requisition_id', 'completed_at',
        'completion_notes', 'labour_hours', 'contractor_cost', 'invoice_reference', 'closed_at', 'rating', 'feedback', 'reopened', 'decision_comment', 'reported_by'];

    protected $casts = ['photos' => 'array', 'due_at' => 'datetime', 'assigned_at' => 'datetime', 'started_at' => 'datetime', 'completed_at' => 'datetime', 'closed_at' => 'datetime',
        'estimate' => 'float', 'labour_hours' => 'float', 'contractor_cost' => 'float', 'rating' => 'integer', 'reopened' => 'integer'];

    public static function hoursFor(string $priority): int
    {
        return self::PRIORITIES[$priority][1] ?? 72;
    }

    public function building()
    {
        return $this->belongsTo(Building::class, 'facility_building_id');
    }

    public function room()
    {
        return $this->belongsTo(Room::class, 'facility_room_id');
    }

    public function asset()
    {
        return $this->belongsTo(Asset::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function technician()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function reporter()
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function requisition()
    {
        return $this->belongsTo(PurchaseRequisition::class, 'purchase_requisition_id');
    }

    public function lines()
    {
        return $this->hasMany(WorkOrderLine::class, 'facility_work_order_id')->orderBy('id');
    }

    public function storeRequisitions()
    {
        return $this->belongsToMany(StoreRequisition::class, 'facility_part_requests', 'facility_work_order_id', 'store_requisition_id')->withTimestamps()->orderBy('store_requisitions.id');
    }

    public function workflows()
    {
        return $this->morphMany(WorkflowInstance::class, 'subject')->orderByDesc('id');
    }

    public function workflow()
    {
        return $this->morphOne(WorkflowInstance::class, 'subject')->latestOfMany();
    }

    public function place(): string
    {
        return collect([$this->room?->label(), $this->building?->label(), $this->asset ? "{$this->asset->number} {$this->asset->name}" : null, $this->location])->filter()->join(' · ');
    }

    public function overdue(): bool
    {
        return in_array($this->status, self::OPEN, true) && $this->due_at !== null && $this->due_at->isPast();
    }
}
