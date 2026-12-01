<?php

namespace Modules\Procurement\Workflow;

use App\Models\User;
use Modules\Procurement\Models\PurchaseRequisition;
use Modules\Procurement\Support\ProcurementAccess;
use Modules\Workflow\Contracts\WorkQueue;

class ProcurementQueue implements WorkQueue
{
    public function __construct(private readonly ProcurementAccess $access) {}

    public function module(): string
    {
        return 'procurement';
    }

    public function items(User $user): array
    {
        if (! $this->access->buyer($user)) {
            return [];
        }

        return [['key' => 'requisitions-to-source', 'count' => PurchaseRequisition::where('status', 'approved')->count(), 'one' => 'requisition to source',
            'many' => 'requisitions to source', 'status' => 'Approved, not yet ordered', 'link' => '/procurement/requisitions']];
    }

    public function mine(User $user): array
    {
        return [];
    }
}
