<?php

namespace Modules\Inventory\Workflow;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\AccessService;
use Modules\Inventory\Models\StoreRequisition;
use Modules\Workflow\Contracts\WorkQueue;

class InventoryQueue implements WorkQueue
{
    public function __construct(private readonly AccessService $access) {}

    public function module(): string
    {
        return 'inventory';
    }

    public function items(User $user): array
    {
        $all = $this->access->can($user, 'inventory.manage');
        $stores = $all ? null : DB::table('store_users')->where('user_id', $user->id)->pluck('store_id')->all();
        if ($stores === []) {
            return [];
        }

        return [['key' => 'requests-to-issue', 'count' => StoreRequisition::whereIn('status', ['approved', 'partial'])->when($stores !== null, fn ($q) => $q->whereIn('store_id', $stores))->count(),
            'one' => 'store request to issue', 'many' => 'store requests to issue', 'status' => 'Approved, waiting for the store', 'link' => '/inventory/requests']];
    }

    public function mine(User $user): array
    {
        return [['key' => 'items-to-confirm', 'count' => \Modules\Inventory\Models\StockDocument::where('status', 'awaiting')->where('received_by_user_id', $user->id)->count(),
            'one' => 'store issue to confirm', 'many' => 'store issues to confirm', 'status' => 'Confirm you received the items', 'link' => '/self-service/store-requests']];
    }
}
