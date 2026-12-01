<?php

namespace Modules\Fleet\Workflow;

use App\Models\User;
use Modules\Core\Services\AccessService;
use Modules\Fleet\Models\FuelRequest;
use Modules\Fleet\Models\TransportRequest;
use Modules\Workflow\Contracts\WorkQueue;

class FleetQueue implements WorkQueue
{
    public function __construct(private readonly AccessService $access) {}

    public function module(): string
    {
        return 'fleet';
    }

    public function items(User $user): array
    {
        $items = [];
        $manage = $this->access->can($user, 'fleet.manage');
        if ($manage) {
            $items[] = ['key' => 'transport-to-allocate', 'count' => TransportRequest::where('status', 'approved')->count(), 'one' => 'transport request', 'many' => 'transport requests',
                'status' => 'Waiting for a vehicle', 'link' => '/fleet/requests'];
        }
        if ($manage || $this->access->can($user, 'fleet.fuel')) {
            $items[] = ['key' => 'fuel-to-issue', 'count' => FuelRequest::where('status', 'approved')->count(), 'one' => 'fuel request', 'many' => 'fuel requests',
                'status' => 'Approved, fuel not issued', 'link' => '/fleet/fuel'];
        }

        return $items;
    }

    public function mine(User $user): array
    {
        return [];
    }
}
