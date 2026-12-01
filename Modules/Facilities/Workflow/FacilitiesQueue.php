<?php

namespace Modules\Facilities\Workflow;

use App\Models\User;
use Modules\Facilities\Models\WorkOrder;
use Modules\Facilities\Support\FacilityAccess;
use Modules\Workflow\Contracts\WorkQueue;

class FacilitiesQueue implements WorkQueue
{
    public function __construct(private readonly FacilityAccess $access) {}

    public function module(): string
    {
        return 'facilities';
    }

    public function items(User $user): array
    {
        $items = [];
        if ($this->access->manages($user)) {
            $items[] = ['key' => 'faults-to-assign', 'count' => WorkOrder::where('status', 'open')->whereNull('assigned_to')->count(), 'one' => 'fault report', 'many' => 'fault reports',
                'status' => 'Not yet assigned', 'link' => '/facilities/work-orders'];
            $items[] = ['key' => 'work-overdue', 'count' => WorkOrder::whereIn('status', WorkOrder::OPEN)->where('due_at', '<', now())->count(), 'one' => 'work order', 'many' => 'work orders',
                'status' => 'Past the fix-by time', 'link' => '/facilities/work-orders'];
        }
        if ($this->access->works($user)) {
            $items[] = ['key' => 'work-assigned', 'count' => WorkOrder::where('assigned_to', $user->id)->whereIn('status', ['assigned', 'in_progress'])->count(), 'one' => 'work order', 'many' => 'work orders',
                'status' => 'Assigned to you', 'link' => '/facilities/work-orders'];
        }

        return $items;
    }

    public function mine(User $user): array
    {
        return [['key' => 'faults-to-confirm', 'count' => WorkOrder::where('status', 'done')->where('reported_by', $user->id)->count(), 'one' => 'fault fixed', 'many' => 'faults fixed',
            'status' => 'Confirm it is fixed', 'link' => '/self-service/faults']];
    }
}
