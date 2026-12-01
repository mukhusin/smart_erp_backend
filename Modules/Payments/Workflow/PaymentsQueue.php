<?php

namespace Modules\Payments\Workflow;

use App\Models\User;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Models\PaymentRequestPayee;
use Modules\Payments\Models\PaymentVoucher;
use Modules\Payments\Support\PaymentAccess;
use Modules\Workflow\Contracts\WorkQueue;

class PaymentsQueue implements WorkQueue
{
    public function __construct(private readonly PaymentAccess $access) {}

    public function module(): string
    {
        return 'payments';
    }

    public function items(User $user): array
    {
        $items = [];
        if ($this->access->finance($user)) {
            $items[] = ['key' => 'requests-to-voucher', 'count' => PaymentRequest::where('status', 'approved')->count(), 'one' => 'payment request waiting for a voucher',
                'many' => 'payment requests waiting for a voucher', 'status' => 'Approved, no voucher yet', 'link' => '/payments/requests'];
        }
        if ($this->access->cashier($user)) {
            $items[] = ['key' => 'vouchers-to-list', 'count' => PaymentVoucher::where('status', 'approved')
                ->whereHas('request.payees', fn ($p) => $p->whereRaw('amount - withholding > 0')->whereDoesntHave('listItems', fn ($i) => PaymentRequestPayee::settling($i)))->count(),
                'one' => 'voucher waiting for a pay list', 'many' => 'vouchers waiting for a pay list', 'status' => 'Not yet on a pay list', 'link' => '/payments/lists/new'];
        }

        return $items;
    }

    public function mine(User $user): array
    {
        $employee = $user->employee?->id;

        return $employee ? [['key' => 'imprest-to-retire', 'count' => PaymentRequest::where('kind', 'imprest')->where('holder_employee_id', $employee)->where('status', 'paid')
            ->whereDate('retire_by', '<', today())->count(), 'one' => 'imprest to retire', 'many' => 'imprests to retire', 'status' => 'Past the retire-by date', 'link' => '/self-service/payment-requests']] : [];
    }
}
