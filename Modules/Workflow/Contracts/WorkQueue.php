<?php

namespace Modules\Workflow\Contracts;

use App\Models\User;

/** Work waiting for a user's office that is not an approval step (for example vouchers to put on a pay list), and what waits for them personally. */
interface WorkQueue
{
    public function module(): string;

    /** @return list<array{key: string, count: int, one: string, many: string, status: string, link: string}> */
    public function items(User $user): array;

    /**
     * What waits for the user personally (their own requests and account).
     *
     * @return list<array{key: string, count: int, one: string, many: string, status: string, link: string}>
     */
    public function mine(User $user): array;
}
