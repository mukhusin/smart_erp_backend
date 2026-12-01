<?php

namespace Modules\Facilities\Actions;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Notifications\Notice;
use Modules\Core\Support\Numbering;
use Modules\Facilities\Models\Room;
use Modules\Facilities\Models\WorkOrder;
use Modules\Facilities\Support\FacilityAccess;
use Modules\Facilities\Support\FacilityFiles;
use Modules\Facilities\Workflow\WorkOrderCostProcess;
use Modules\Inventory\Actions\ManageStoreRequisitions;
use Modules\Inventory\Models\StockDocument;
use Modules\Procurement\Actions\ManageRequisitions;
use Modules\Workflow\Models\WorkflowInstance;
use Modules\Workflow\Services\WorkflowEngine;

class ManageWorkOrders
{
    public const CONFIRM_DAYS = 3;

    public function __construct(private readonly WorkflowEngine $workflow, private readonly FacilityAccess $access) {}

    /** @param list<UploadedFile> $photos */
    public function report(array $data, array $photos, User $by): WorkOrder
    {
        $room = ! empty($data['facility_room_id']) ? Room::findOrFail($data['facility_room_id']) : null;
        $building = $room?->facility_building_id ?? ($data['facility_building_id'] ?? null);
        if (! $building && empty($data['asset_id']) && empty($data['location'])) {
            throw ValidationException::withMessages(['facility_room_id' => 'Say where the problem is: a room, a building or a short description of the place.']);
        }
        $priority = $data['priority'] ?? 'normal';

        return DB::transaction(function () use ($data, $photos, $by, $room, $building, $priority) {
            $w = WorkOrder::create(['number' => Numbering::next(WorkOrder::class, 'WO'), 'facility_building_id' => $building, 'facility_room_id' => $room?->id,
                'asset_id' => $data['asset_id'] ?? null, 'location' => $data['location'] ?? null, 'category' => $data['category'], 'priority' => $priority, 'title' => $data['title'],
                'description' => $data['description'] ?? null, 'status' => 'open', 'department_id' => $room?->department_id ?? $by->employee?->department_id,
                'due_at' => now()->addHours(WorkOrder::hoursFor($priority)), 'reported_by' => $by->id]);
            if ($photos) {
                $w->update(['photos' => collect($photos)->map(fn (UploadedFile $f) => ['path' => FacilityFiles::store($f, $w->company_id, "work-orders/{$w->id}"),
                    'name' => mb_substr($f->getClientOriginalName(), 0, 200)])->all()]);
            }
            $notice = new Notice(($priority === 'urgent' ? 'Urgent fault: ' : 'Fault reported: ').$w->title, "{$w->number} · ".($w->place() ?: 'no place given'), "/facilities/work-orders/{$w->id}", 'building-gear');
            foreach ($this->access->managers()->reject(fn ($u) => $u->id === $by->id) as $user) {
                $user->notify($notice);
            }

            return $w->refresh();
        });
    }

    public function assign(WorkOrder $w, array $data, User $by): WorkOrder
    {
        if (! in_array($w->status, ['open', 'assigned', 'in_progress'], true)) {
            throw ValidationException::withMessages(['work_order' => 'Only an open work order can be assigned.']);
        }
        $tech = User::where('company_id', $w->company_id)->where('is_active', true)->findOrFail($data['assigned_to']);
        if (! $this->access->works($tech)) {
            throw ValidationException::withMessages(['assigned_to' => 'This person is not a facilities technician.']);
        }
        $priority = $data['priority'] ?? $w->priority;
        $changed = $tech->id !== $w->assigned_to;
        $w->update(['assigned_to' => $tech->id, 'assigned_at' => $changed ? now() : $w->assigned_at, 'priority' => $priority, 'category' => $data['category'] ?? $w->category,
            'due_at' => $priority !== $w->priority ? $w->created_at->copy()->addHours(WorkOrder::hoursFor($priority)) : $w->due_at,
            'status' => $w->status === 'open' ? 'assigned' : $w->status]);
        if ($changed && $tech->id !== $by->id) {
            $tech->notify(new Notice('Work order for you', "{$w->number} {$w->title} · ".($w->place() ?: '').' · fix by '.$w->due_at?->format('d M H:i'), "/facilities/work-orders/{$w->id}", 'building-gear'));
        }

        return $w->refresh();
    }

    public function start(WorkOrder $w, User $by): WorkOrder
    {
        $this->mustWork($w, $by);
        if (! in_array($w->status, ['open', 'assigned'], true)) {
            throw ValidationException::withMessages(['work_order' => 'Start a work order that is not yet started.']);
        }
        $w->update(['status' => 'in_progress', 'started_at' => now(), 'assigned_to' => $w->assigned_to ?? $by->id, 'assigned_at' => $w->assigned_at ?? now()]);

        return $w->refresh();
    }

    /** Materials from a store: a store request charged to the technician's department (or the one chosen). */
    public function requestParts(WorkOrder $w, array $data, User $by): WorkOrder
    {
        $this->mustWork($w, $by);
        if (! in_array($w->status, ['open', 'assigned', 'in_progress'], true)) {
            throw ValidationException::withMessages(['work_order' => 'Request materials while the work is open.']);
        }
        $department = $data['department_id'] ?? $by->employee?->department_id ?? $w->department_id;
        if (! $department) {
            throw ValidationException::withMessages(['department_id' => 'Choose the department the materials are charged to.']);
        }

        return DB::transaction(function () use ($w, $data, $by, $department) {
            $requests = app(ManageStoreRequisitions::class);
            $r = $requests->save(null, ['store_id' => $data['store_id'], 'department_id' => $department, 'purpose' => mb_substr("{$w->number}: {$w->title}", 0, 500), 'lines' => $data['lines']], $by);
            $requests->submit($r, $by);
            $w->storeRequisitions()->attach($r->id);
            if ($w->status !== 'in_progress') {
                $w->update(['status' => 'in_progress', 'started_at' => now(), 'assigned_to' => $w->assigned_to ?? $by->id, 'assigned_at' => $w->assigned_at ?? now()]);
            }

            return $w->refresh();
        });
    }

    /** Work that has to be bought (contractor or purchased materials): priced, approved, then a purchase requisition. */
    public function quote(WorkOrder $w, array $data, User $by): WorkOrder
    {
        $this->mustWork($w, $by);
        if (! in_array($w->status, ['open', 'assigned', 'in_progress'], true)) {
            throw ValidationException::withMessages(['work_order' => 'Price the work while it is open.']);
        }
        if ($w->purchase_requisition_id) {
            throw ValidationException::withMessages(['work_order' => 'This work order already has an approved cost.']);
        }
        $lines = array_values(array_filter($data['lines'], fn ($l) => (float) ($l['quantity'] ?? 0) > 0 && (float) ($l['unit_cost'] ?? 0) > 0));
        if (! $lines) {
            throw ValidationException::withMessages(['lines' => 'Add at least one priced line.']);
        }
        $estimate = round(array_sum(array_map(fn ($l) => (float) $l['quantity'] * (float) $l['unit_cost'], $lines)), 2);

        return DB::transaction(function () use ($w, $data, $by, $lines, $estimate) {
            $w->lines()->delete();
            foreach ($lines as $l) {
                $w->lines()->create(['kind' => $l['kind'] ?? 'parts', 'description' => $l['description'], 'quantity' => round((float) $l['quantity'], 2),
                    'unit_cost' => round((float) $l['unit_cost'], 2), 'amount' => round((float) $l['quantity'] * (float) $l['unit_cost'], 2)]);
            }
            $w->update(['findings' => $data['findings'], 'supplier_id' => $data['supplier_id'] ?? null, 'estimate' => $estimate, 'department_id' => $data['department_id'],
                'budget_item_id' => $data['budget_item_id'], 'status' => 'costing', 'started_at' => $w->started_at ?? now(), 'decision_comment' => null,
                'assigned_to' => $w->assigned_to ?? $by->id, 'assigned_at' => $w->assigned_at ?? now()]);
            if (! $this->workflow->start(WorkOrderCostProcess::KEY, $w, $by)) {
                $this->costApproved($w);
            }

            return $w->refresh();
        });
    }

    public function costApproved(WorkOrder $w): void
    {
        DB::transaction(function () use ($w) {
            $w->load(['lines', 'technician']);
            $by = $w->technician;
            if ($by) {
                $req = app(ManageRequisitions::class);
                $r = $req->save(null, ['department_id' => $w->department_id, 'title' => mb_substr("Facility work {$w->number}: {$w->title}", 0, 200),
                    'purpose' => mb_substr("{$w->number}: ".($w->findings ?: $w->title), 0, 3000), 'kind' => 'normal',
                    'lines' => $w->lines->map(fn ($l) => ['description' => $l->description, 'quantity' => $l->quantity, 'estimated_unit_cost' => $l->unit_cost, 'budget_item_id' => $w->budget_item_id])->all()], $by);
                $req->submit($r, $by);
                $w->update(['purchase_requisition_id' => $r->id]);
            }
            $w->update(['status' => 'in_progress']);
        });
        $w->technician?->notify(new Notice('Repair cost approved', "{$w->number} {$w->title}".($w->purchase_requisition_id ? ': the requisition is with procurement.' : '.'), "/facilities/work-orders/{$w->id}", 'building-gear'));
    }

    public function costRejected(WorkOrder $w, ?string $comment, bool $withdrawn): void
    {
        $w->update(['status' => 'in_progress', 'decision_comment' => $withdrawn ? null : $comment]);
        if (! $withdrawn) {
            $w->technician?->notify(new Notice('Repair cost sent back', "{$w->number}: {$comment}", "/facilities/work-orders/{$w->id}", 'building-gear'));
        }
    }

    public function complete(WorkOrder $w, array $data, User $by): WorkOrder
    {
        $this->mustWork($w, $by);
        if (! in_array($w->status, ['open', 'assigned', 'in_progress'], true)) {
            throw ValidationException::withMessages(['work_order' => 'Only open work can be marked fixed.']);
        }
        $self = $w->reported_by === null || $w->reported_by === $by->id;
        $w->update(['status' => $self ? 'closed' : 'done', 'completed_at' => now(), 'closed_at' => $self ? now() : null, 'started_at' => $w->started_at ?? now(),
            'assigned_to' => $w->assigned_to ?? $by->id, 'assigned_at' => $w->assigned_at ?? now(), 'completion_notes' => $data['completion_notes'], 'labour_hours' => $data['labour_hours'] ?? null,
            'contractor_cost' => $data['contractor_cost'] ?? ($w->purchase_requisition_id ? $w->estimate : null), 'invoice_reference' => $data['invoice_reference'] ?? null]);
        if (! $self) {
            $w->reporter?->notify(new Notice('Your fault is fixed', "{$w->number} {$w->title}: please confirm, or say it is not fixed. It closes by itself after ".self::CONFIRM_DAYS.' days.',
                "/facilities/work-orders/{$w->id}", 'building-check', scope: 'self'));
        }

        return $w->refresh();
    }

    /** The person who reported it says whether it is really fixed. */
    public function confirm(WorkOrder $w, array $data, User $by): WorkOrder
    {
        if ($w->status !== 'done' || $w->reported_by !== $by->id) {
            throw ValidationException::withMessages(['work_order' => 'Only the person who reported it can confirm the fix.']);
        }
        if ($data['fixed']) {
            $w->update(['status' => 'closed', 'closed_at' => now(), 'rating' => $data['rating'] ?? null, 'feedback' => $data['feedback'] ?? null]);
        } else {
            $w->update(['status' => 'in_progress', 'completed_at' => null, 'reopened' => $w->reopened + 1, 'feedback' => $data['feedback'] ?? null]);
            $notice = new Notice('Fault not fixed', "{$w->number} {$w->title}: ".($data['feedback'] ?? 'reopened by the requester.'), "/facilities/work-orders/{$w->id}", 'building-exclamation');
            foreach ($this->access->managers()->push($w->technician)->filter()->unique('id') as $user) {
                $user->notify($notice);
            }
        }

        return $w->refresh();
    }

    public function autoClose(): int
    {
        return WorkOrder::where('status', 'done')->where('completed_at', '<=', now()->subDays(self::CONFIRM_DAYS))->update(['status' => 'closed', 'closed_at' => now()]);
    }

    public function cancel(WorkOrder $w, string $reason, User $by): WorkOrder
    {
        $mine = $w->reported_by === $by->id && $w->status === 'open';
        if (! ($mine || ($this->access->manages($by) && in_array($w->status, ['open', 'assigned', 'in_progress'], true)))) {
            throw ValidationException::withMessages(['work_order' => 'This work order cannot be cancelled now.']);
        }
        $w->update(['status' => 'cancelled', 'decision_comment' => $reason, 'closed_at' => now()]);
        if (! $mine) {
            $w->reporter?->notify(new Notice('Fault report closed', "{$w->number} {$w->title}: {$reason}", "/facilities/work-orders/{$w->id}", 'building-x', scope: 'self'));
        }

        return $w->refresh();
    }

    public function withdrawCost(WorkOrder $w, User $by): void
    {
        $instance = $w->workflow()->where('status', WorkflowInstance::PENDING)->first();
        if ($w->status !== 'costing' || ! $instance || $instance->initiated_by !== $by->id) {
            throw ValidationException::withMessages(['work_order' => 'Only your cost waiting for approval can be withdrawn.']);
        }
        $this->workflow->cancel($instance, $by);
    }

    public function partsCost(WorkOrder $w): float
    {
        $ids = $w->storeRequisitions->pluck('id');

        return $ids->isEmpty() ? 0.0 : round((float) StockDocument::whereIn('store_requisition_id', $ids)->where('kind', 'issue')->where('status', 'posted')->sum('value'), 2);
    }

    private function mustWork(WorkOrder $w, User $by): void
    {
        if (! ($this->access->manages($by) || ($this->access->works($by) && ($w->assigned_to === null || $w->assigned_to === $by->id)))) {
            throw ValidationException::withMessages(['work_order' => 'This work order is assigned to someone else.']);
        }
    }
}
