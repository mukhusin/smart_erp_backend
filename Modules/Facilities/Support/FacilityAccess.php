<?php

namespace Modules\Facilities\Support;

use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Support\Collection;
use Modules\Core\Services\AccessService;

class FacilityAccess
{
    public function __construct(private readonly AccessService $access) {}

    public function manages(User $user): bool
    {
        return $this->access->can($user, 'facilities.manage');
    }

    public function works(User $user): bool
    {
        return $this->manages($user) || $this->access->can($user, 'facilities.work');
    }

    public function sees(User $user): bool
    {
        return $this->manages($user) || $this->access->can($user, 'facilities.view');
    }

    /** @return Collection<int, User> */
    public function managers(): Collection
    {
        return $this->company()->filter(fn (User $u) => $this->manages($u))->values();
    }

    /** @return Collection<int, User> */
    public function technicians(): Collection
    {
        return $this->company()->filter(fn (User $u) => $this->works($u))->values();
    }

    /** @return Collection<int, User> */
    private function company(): Collection
    {
        return User::where('company_id', app(CompanyContext::class)->id())->where('is_active', true)->with('employee')->get();
    }
}
