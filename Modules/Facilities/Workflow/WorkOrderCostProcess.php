<?php

namespace Modules\Facilities\Workflow;

use Illuminate\Database\Eloquent\Model;
use Modules\Facilities\Actions\ManageWorkOrders;
use Modules\Workflow\Contracts\HasAmount;
use Modules\Workflow\Contracts\WorkflowProcess;

class WorkOrderCostProcess implements HasAmount, WorkflowProcess
{
    public const KEY = 'facility-work-cost';

    public function key(): string
    {
        return self::KEY;
    }

    public function module(): string
    {
        return 'facilities';
    }

    public function name(): string
    {
        return 'Facility repair cost';
    }

    public function description(): string
    {
        return 'Work on a building, room or equipment that needs a contractor or purchased materials. Once approved a purchase requisition goes to procurement.';
    }

    public function summary(Model $subject): array
    {
        $subject->loadMissing(['room', 'building', 'asset', 'technician']);

        return [
            'title' => "{$subject->number} {$subject->title}",
            'lines' => array_values(array_filter([$subject->place(), $subject->findings, 'Estimate '.number_format($subject->estimate, 2), $subject->technician ? 'By '.$subject->technician->display_name : null])),
            'link' => "/facilities/work-orders/{$subject->id}",
        ];
    }

    public function amount(Model $subject): ?float
    {
        return (float) $subject->estimate;
    }

    public function branchId(Model $subject): ?int
    {
        return $subject->building?->site?->company_branch_id;
    }

    public function departmentId(Model $subject): ?int
    {
        return $subject->department_id;
    }

    public function employeeId(Model $subject): ?int
    {
        return null;
    }

    public function onApproved(Model $subject): void
    {
        app(ManageWorkOrders::class)->costApproved($subject);
    }

    public function onRejected(Model $subject, ?string $comment): void
    {
        app(ManageWorkOrders::class)->costRejected($subject, $comment, $comment === 'Withdrawn by the requester.');
    }
}
