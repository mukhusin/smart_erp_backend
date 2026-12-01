<?php

namespace Modules\Facilities\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CompanyContext;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Facilities\Actions\ManageWorkOrders;
use Modules\Facilities\Models\WorkOrder;
use Modules\Facilities\Models\WorkOrderLine;
use Modules\Facilities\Support\FacilityAccess;
use Modules\Facilities\Support\FacilityFiles;
use Modules\Inventory\Models\StoreRequisition;
use Modules\Procurement\Models\PurchaseRequisition;
use Modules\Workflow\Services\WorkflowEngine;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @tags Facilities: work orders
 */
class WorkOrderController extends Controller
{
    public function __construct(private readonly FacilityAccess $access, private readonly ManageWorkOrders $orders) {}

    /**
     * Work orders. Facilities staff see all; technicians see theirs and unassigned ones; everyone else sees what they reported.
     *
     * @response array{data: list<array{id: int, number: string, title: string, place: string, category: string, category_label: string, priority: string, priority_label: string, status: string, status_label: string, overdue: bool, due_at: string|null, technician: string|null, reported_by: string|null, waiting_for: string|null, created_at: string}>, meta: array{current_page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null}}
     */
    #[QueryParameter('status', description: 'A status, `open` (not yet fixed), `overdue`, or empty for all.', type: 'string')]
    #[QueryParameter('mine', description: 'Only what I reported.', type: 'boolean')]
    #[QueryParameter('assigned', description: 'Only what is assigned to me.', type: 'boolean')]
    #[QueryParameter('category', type: 'string')]
    #[QueryParameter('priority', type: 'string')]
    #[QueryParameter('building_id', type: 'integer')]
    #[QueryParameter('room_id', type: 'integer')]
    #[QueryParameter('asset_id', type: 'integer')]
    #[QueryParameter('search', type: 'string')]
    #[QueryParameter('page', type: 'integer', default: 1)]
    #[QueryParameter('per_page', type: 'integer', default: 10)]
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $sees = $this->access->sees($user);
        $works = $this->access->works($user);
        $status = (string) $request->query('status');
        $page = WorkOrder::with(['room', 'building', 'asset', 'technician', 'reporter', 'workflow.steps'])
            ->when($request->boolean('mine') || (! $sees && ! $works), fn ($q) => $q->where('reported_by', $user->id))
            ->when(! $sees && $works && ! $request->boolean('mine'), fn ($q) => $q->where(fn ($q) => $q->where('assigned_to', $user->id)->orWhereNull('assigned_to')->orWhere('reported_by', $user->id)))
            ->when($request->boolean('assigned'), fn ($q) => $q->where('assigned_to', $user->id))
            ->when($status === 'open', fn ($q) => $q->whereIn('status', WorkOrder::OPEN))
            ->when($status === 'overdue', fn ($q) => $q->whereIn('status', WorkOrder::OPEN)->where('due_at', '<', now()))
            ->when($status && ! in_array($status, ['open', 'overdue'], true), fn ($q) => $q->where('status', $status))
            ->when($request->query('category'), fn ($q, $v) => $q->where('category', $v))
            ->when($request->query('priority'), fn ($q, $v) => $q->where('priority', $v))
            ->when($request->query('building_id'), fn ($q, $v) => $q->where('facility_building_id', $v))
            ->when($request->query('room_id'), fn ($q, $v) => $q->where('facility_room_id', $v))
            ->when($request->query('asset_id'), fn ($q, $v) => $q->where('asset_id', $v))
            ->when($request->query('search'), fn ($q, $s) => $q->where(fn ($q) => $q->where('number', 'like', "%{$s}%")->orWhere('title', 'like', "%{$s}%")->orWhere('location', 'like', "%{$s}%")
                ->orWhereHas('room', fn ($r) => $r->where('name', 'like', "%{$s}%"))->orWhereHas('building', fn ($b) => $b->where('name', 'like', "%{$s}%"))))
            ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")->orderByDesc('id')
            ->paginate(min((int) $request->query('per_page', 10), 100));

        return response()->json([
            'data' => collect($page->items())->map(fn (WorkOrder $w) => ['id' => $w->id, 'number' => $w->number, 'title' => $w->title, 'place' => $w->place(), 'category' => $w->category,
                'category_label' => WorkOrder::CATEGORIES[$w->category] ?? $w->category, 'priority' => $w->priority, 'priority_label' => WorkOrder::PRIORITIES[$w->priority][0] ?? $w->priority,
                'status' => $w->status, 'status_label' => WorkOrder::STATUS_LABELS[$w->status] ?? $w->status, 'overdue' => $w->overdue(), 'due_at' => $w->due_at?->toIso8601String(),
                'technician' => $w->technician?->display_name, 'reported_by' => $w->reporter?->display_name,
                'waiting_for' => $w->status === 'costing' ? $w->workflow?->steps->firstWhere('status', 'pending')?->name : null, 'created_at' => $w->created_at->toIso8601String()])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
        ]);
    }

    /**
     * A work order with its materials, cost and history.
     *
     * @response array{data: array{id: int, number: string, title: string, description: string|null, place: string, building_id: int|null, room_id: int|null, asset_id: int|null, asset: string|null, location: string|null, department: string|null, category: string, category_label: string, priority: string, priority_label: string, status: string, status_label: string, overdue: bool, due_at: string|null, photos: list<array{index: int, name: string}>, technician_id: int|null, technician: string|null, assigned_at: string|null, started_at: string|null, supplier_id: int|null, supplier: string|null, findings: string|null, estimate: float, department_id: int|null, budget_item_id: int|null, lines: list<array{id: int, kind: string, kind_label: string, description: string, quantity: float, unit_cost: float, amount: float}>, requisition: array{id: int, number: string, status_label: string}|null, store_requests: list<array{id: int, number: string, status_label: string}>, parts_cost: float, contractor_cost: float|null, total_cost: float, completed_at: string|null, completion_notes: string|null, labour_hours: float|null, invoice_reference: string|null, closed_at: string|null, rating: int|null, feedback: string|null, reopened: int, waiting_for: string|null, decision_comment: string|null, reported_by: string|null, created_at: string, can: array{assign: bool, start: bool, parts: bool, quote: bool, withdraw_cost: bool, complete: bool, confirm: bool, cancel: bool}}}
     */
    public function show(Request $request, WorkOrder $workOrder, WorkflowEngine $engine): JsonResponse
    {
        $w = $workOrder->load(['room', 'building', 'asset', 'department', 'technician', 'reporter', 'supplier', 'lines', 'storeRequisitions', 'workflow.steps']);
        $user = $request->user();
        $approver = $w->workflow && ($w->workflow->steps()->where('acted_by', $user->id)->exists() || $engine->canAct($user, $w->workflow));
        abort_unless($w->reported_by === $user->id || $this->access->sees($user) || $this->access->works($user) || $approver, 403);
        $manage = $this->access->manages($user);
        $mineToWork = $manage || ($this->access->works($user) && ($w->assigned_to === null || $w->assigned_to === $user->id));
        $active = in_array($w->status, ['open', 'assigned', 'in_progress'], true);
        $req = $w->purchase_requisition_id ? PurchaseRequisition::find($w->purchase_requisition_id) : null;
        $parts = $this->orders->partsCost($w);

        return response()->json(['data' => [
            'id' => $w->id, 'number' => $w->number, 'title' => $w->title, 'description' => $w->description, 'place' => $w->place(), 'building_id' => $w->facility_building_id,
            'room_id' => $w->facility_room_id, 'asset_id' => $w->asset_id, 'asset' => $w->asset ? "{$w->asset->number} {$w->asset->name}" : null, 'location' => $w->location,
            'department' => $w->department?->name, 'category' => $w->category, 'category_label' => WorkOrder::CATEGORIES[$w->category] ?? $w->category, 'priority' => $w->priority,
            'priority_label' => WorkOrder::PRIORITIES[$w->priority][0] ?? $w->priority, 'status' => $w->status, 'status_label' => WorkOrder::STATUS_LABELS[$w->status] ?? $w->status,
            'overdue' => $w->overdue(), 'due_at' => $w->due_at?->toIso8601String(),
            'photos' => collect($w->photos ?? [])->map(fn ($p, $i) => ['index' => $i, 'name' => $p['name'] ?? 'photo'])->values(),
            'technician_id' => $w->assigned_to, 'technician' => $w->technician?->display_name, 'assigned_at' => $w->assigned_at?->toIso8601String(), 'started_at' => $w->started_at?->toIso8601String(),
            'supplier_id' => $w->supplier_id, 'supplier' => $w->supplier?->name, 'findings' => $w->findings, 'estimate' => $w->estimate, 'department_id' => $w->department_id,
            'budget_item_id' => $w->budget_item_id,
            'lines' => $w->lines->map(fn (WorkOrderLine $l) => ['id' => $l->id, 'kind' => $l->kind, 'kind_label' => WorkOrderLine::KINDS[$l->kind] ?? $l->kind, 'description' => $l->description,
                'quantity' => $l->quantity, 'unit_cost' => $l->unit_cost, 'amount' => $l->amount])->values(),
            'requisition' => $req ? ['id' => $req->id, 'number' => $req->number, 'status_label' => PurchaseRequisition::STATUS_LABELS[$req->status] ?? $req->status] : null,
            'store_requests' => $w->storeRequisitions->map(fn (StoreRequisition $r) => ['id' => $r->id, 'number' => $r->number, 'status_label' => StoreRequisition::STATUS_LABELS[$r->status] ?? $r->status])->values(),
            'parts_cost' => $parts, 'contractor_cost' => $w->contractor_cost, 'total_cost' => round($parts + (float) $w->contractor_cost, 2),
            'completed_at' => $w->completed_at?->toIso8601String(), 'completion_notes' => $w->completion_notes, 'labour_hours' => $w->labour_hours, 'invoice_reference' => $w->invoice_reference,
            'closed_at' => $w->closed_at?->toIso8601String(), 'rating' => $w->rating, 'feedback' => $w->feedback, 'reopened' => $w->reopened,
            'waiting_for' => $w->status === 'costing' ? $w->workflow?->steps->firstWhere('status', 'pending')?->name : null, 'decision_comment' => $w->decision_comment,
            'reported_by' => $w->reporter?->display_name, 'created_at' => $w->created_at->toIso8601String(),
            'can' => [
                'assign' => $manage && in_array($w->status, ['open', 'assigned', 'in_progress'], true),
                'start' => $mineToWork && in_array($w->status, ['open', 'assigned'], true),
                'parts' => $mineToWork && $active,
                'quote' => $mineToWork && $active && ! $w->purchase_requisition_id,
                'withdraw_cost' => $w->status === 'costing' && $w->workflow?->initiated_by === $user->id,
                'complete' => $mineToWork && $active,
                'confirm' => $w->status === 'done' && $w->reported_by === $user->id,
                'cancel' => ($w->status === 'open' && $w->reported_by === $user->id) || ($manage && in_array($w->status, ['open', 'assigned', 'in_progress'], true)),
            ],
        ]]);
    }

    /**
     * Report a fault. Anyone may; it goes to the facilities office.
     *
     * @response array{data: array{id: int, number: string, status: string}}
     */
    public function store(Request $request): JsonResponse
    {
        $company = app(CompanyContext::class)->id();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:3000'],
            'category' => ['required', Rule::in(array_keys(WorkOrder::CATEGORIES))],
            'priority' => ['nullable', Rule::in(array_keys(WorkOrder::PRIORITIES))],
            'facility_building_id' => ['nullable', 'integer', Rule::exists('facility_buildings', 'id')->where('company_id', $company)],
            'facility_room_id' => ['nullable', 'integer', Rule::exists('facility_rooms', 'id')->where('company_id', $company)],
            /** Equipment (for example medical equipment) from the fixed asset register. */
            'asset_id' => ['nullable', 'integer', Rule::exists('assets', 'id')->where('company_id', $company)],
            'location' => ['nullable', 'string', 'max:255'],
            'photos' => ['nullable', 'array', 'max:4'],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png', 'max:8192'],
        ]);
        $w = $this->orders->report($data, $request->file('photos', []), $request->user());

        return response()->json(['data' => ['id' => $w->id, 'number' => $w->number, 'status' => $w->status]], 201);
    }

    /** @response array{data: array{id: int, status: string}} */
    public function assign(Request $request, WorkOrder $workOrder): JsonResponse
    {
        abort_unless($this->access->manages($request->user()), 403);
        $data = $request->validate([
            'assigned_to' => ['required', 'integer'],
            'priority' => ['nullable', Rule::in(array_keys(WorkOrder::PRIORITIES))],
            'category' => ['nullable', Rule::in(array_keys(WorkOrder::CATEGORIES))],
        ]);

        return $this->done($this->orders->assign($workOrder, $data, $request->user()));
    }

    /** @response array{data: array{id: int, status: string}} */
    public function start(Request $request, WorkOrder $workOrder): JsonResponse
    {
        return $this->done($this->orders->start($workOrder, $request->user()));
    }

    /**
     * Materials from a store (a store request for the store to issue).
     *
     * @response array{data: array{id: int, status: string}}
     */
    public function parts(Request $request, WorkOrder $workOrder): JsonResponse
    {
        abort_unless($this->access->works($request->user()), 403);
        $company = app(CompanyContext::class)->id();
        $data = $request->validate([
            'store_id' => ['required', 'integer', Rule::exists('stores', 'id')->where('company_id', $company)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('company_id', $company)],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->done($this->orders->requestParts($workOrder, $data, $request->user()));
    }

    /**
     * Price work that must be bought (contractor or purchased materials) and send it for approval.
     *
     * @response array{data: array{id: int, status: string}}
     */
    public function quote(Request $request, WorkOrder $workOrder): JsonResponse
    {
        abort_unless($this->access->works($request->user()), 403);
        $company = app(CompanyContext::class)->id();
        $data = $request->validate([
            'findings' => ['required', 'string', 'max:3000'],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->where('company_id', $company)],
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('company_id', $company)],
            'budget_item_id' => ['required', 'integer', Rule::exists('budget_items', 'id')->where('company_id', $company)],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.kind' => ['nullable', Rule::in(array_keys(WorkOrderLine::KINDS))],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_cost' => ['required', 'numeric', 'gt:0'],
        ]);

        return $this->done($this->orders->quote($workOrder, $data, $request->user()));
    }

    /** @response array{data: array{id: int, status: string}} */
    public function withdrawCost(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $this->orders->withdrawCost($workOrder, $request->user());

        return $this->done($workOrder->refresh());
    }

    /** @response array{data: array{id: int, status: string}} */
    public function complete(Request $request, WorkOrder $workOrder): JsonResponse
    {
        abort_unless($this->access->works($request->user()), 403);
        $data = $request->validate([
            'completion_notes' => ['required', 'string', 'max:3000'],
            'labour_hours' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            /** What the contractor finally charged. */
            'contractor_cost' => ['nullable', 'numeric', 'min:0'],
            'invoice_reference' => ['nullable', 'string', 'max:60'],
        ]);

        return $this->done($this->orders->complete($workOrder, $data, $request->user()));
    }

    /** @response array{data: array{id: int, status: string}} */
    public function confirm(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $data = $request->validate([
            'fixed' => ['required', 'boolean'],
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'feedback' => ['nullable', 'string', 'max:1000', 'required_if:fixed,false'],
        ]);

        return $this->done($this->orders->confirm($workOrder, $data, $request->user()));
    }

    /** @response array{data: array{id: int, status: string}} */
    public function cancel(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return $this->done($this->orders->cancel($workOrder, $data['reason'], $request->user()));
    }

    public function photo(Request $request, WorkOrder $workOrder, int $index): StreamedResponse
    {
        $user = $request->user();
        abort_unless($workOrder->reported_by === $user->id || $this->access->sees($user) || $this->access->works($user), 403);
        $photo = ($workOrder->photos ?? [])[$index] ?? abort(404);

        return FacilityFiles::response($photo['path'], $photo['name'] ?? 'photo');
    }

    private function done(WorkOrder $w): JsonResponse
    {
        return response()->json(['data' => ['id' => $w->id, 'status' => $w->status]]);
    }
}
