<?php

namespace Modules\Facilities\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Facilities\Models\Building;
use Modules\Facilities\Models\WorkOrder;
use Modules\Facilities\Support\FacilityAccess;

/**
 * @tags Facilities: dashboard
 */
class DashboardController extends Controller
{
    public function __construct(private readonly FacilityAccess $access) {}

    /**
     * Help desk figures: open work, speed against target, cost over the last 12 months.
     *
     * @response array{data: array{open: int, overdue: int, urgent_open: int, waiting_confirmation: int, opened_month: int, closed_month: int, avg_hours_to_fix: float|null, on_time: float|null, satisfaction: float|null, by_status: list<array{status: string, label: string, count: int}>, by_category: list<array{category: string, label: string, open: int, closed_12m: int}>, cost_by_building: list<array{building: string, parts: float, contractor: float, total: float}>, cost_trend: list<array{month: string, parts: float, contractor: float}>, urgent: list<array{id: int, number: string, title: string, place: string, status_label: string, overdue: bool, technician: string|null}>}}
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless($this->access->sees($request->user()) || $this->access->works($request->user()), 403);
        $month = now()->startOfMonth();
        $year = now()->subMonths(11)->startOfMonth();
        $fixed = WorkOrder::whereIn('status', ['done', 'closed'])->whereNotNull('completed_at')->where('completed_at', '>=', $month)->get(['created_at', 'completed_at', 'due_at']);
        $rated = WorkOrder::where('status', 'closed')->whereNotNull('rating')->where('closed_at', '>=', $year)->avg('rating');
        $parts = DB::table('facility_part_requests as p')->join('stock_documents as d', fn ($j) => $j->on('d.store_requisition_id', '=', 'p.store_requisition_id')->where('d.kind', 'issue')->where('d.status', 'posted'))
            ->join('facility_work_orders as w', 'w.id', '=', 'p.facility_work_order_id')->where('w.company_id', app(\App\Services\CompanyContext::class)->id())->where('d.date', '>=', $year->toDateString())
            ->get(['w.facility_building_id as building', 'd.date', 'd.value']);
        $contract = WorkOrder::whereNotNull('contractor_cost')->where('completed_at', '>=', $year)->get(['facility_building_id', 'completed_at', 'contractor_cost']);
        $names = Building::pluck('name', 'id');
        $buildings = collect($names->keys())->push(null)->map(fn ($id) => [
            'building' => $id ? $names[$id] : 'No building',
            'parts' => round((float) $parts->where('building', $id)->sum('value'), 2),
            'contractor' => round((float) $contract->where('facility_building_id', $id)->sum('contractor_cost'), 2),
        ])->map(fn ($r) => $r + ['total' => round($r['parts'] + $r['contractor'], 2)])->filter(fn ($r) => $r['total'] > 0)->sortByDesc('total')->values();
        $trend = collect(range(0, 11))->map(function ($i) use ($year, $parts, $contract) {
            $m = $year->copy()->addMonths($i);
            $key = $m->format('Y-m');

            return ['month' => $key, 'parts' => round((float) $parts->filter(fn ($p) => substr((string) $p->date, 0, 7) === $key)->sum('value'), 2),
                'contractor' => round((float) $contract->filter(fn ($c) => $c->completed_at->format('Y-m') === $key)->sum('contractor_cost'), 2)];
        });
        $counts = WorkOrder::groupBy('status')->pluck(DB::raw('count(*)'), 'status');
        $openByCat = WorkOrder::whereIn('status', WorkOrder::OPEN)->groupBy('category')->pluck(DB::raw('count(*)'), 'category');
        $closedByCat = WorkOrder::whereIn('status', ['done', 'closed'])->where('completed_at', '>=', $year)->groupBy('category')->pluck(DB::raw('count(*)'), 'category');

        return response()->json(['data' => [
            'open' => WorkOrder::whereIn('status', WorkOrder::OPEN)->count(),
            'overdue' => WorkOrder::whereIn('status', WorkOrder::OPEN)->where('due_at', '<', now())->count(),
            'urgent_open' => WorkOrder::whereIn('status', WorkOrder::OPEN)->where('priority', 'urgent')->count(),
            'waiting_confirmation' => (int) ($counts['done'] ?? 0),
            'opened_month' => WorkOrder::where('created_at', '>=', $month)->count(),
            'closed_month' => $fixed->count(),
            'avg_hours_to_fix' => $fixed->isEmpty() ? null : round($fixed->avg(fn ($w) => $w->created_at->diffInMinutes($w->completed_at) / 60), 1),
            'on_time' => $fixed->isEmpty() ? null : round(100 * $fixed->filter(fn ($w) => $w->due_at === null || $w->completed_at->lte($w->due_at))->count() / $fixed->count(), 1),
            'satisfaction' => $rated === null ? null : round((float) $rated, 1),
            'by_status' => collect(WorkOrder::STATUS_LABELS)->map(fn ($l, $s) => ['status' => $s, 'label' => $l, 'count' => (int) ($counts[$s] ?? 0)])->values(),
            'by_category' => collect(WorkOrder::CATEGORIES)->map(fn ($l, $c) => ['category' => $c, 'label' => $l, 'open' => (int) ($openByCat[$c] ?? 0), 'closed_12m' => (int) ($closedByCat[$c] ?? 0)])
                ->filter(fn ($r) => $r['open'] + $r['closed_12m'] > 0)->values(),
            'cost_by_building' => $buildings,
            'cost_trend' => $trend,
            'urgent' => WorkOrder::with(['room', 'building', 'asset', 'technician'])->whereIn('status', WorkOrder::OPEN)
                ->where(fn ($q) => $q->where('priority', 'urgent')->orWhere('due_at', '<', now()))->orderBy('due_at')->limit(10)->get()
                ->map(fn (WorkOrder $w) => ['id' => $w->id, 'number' => $w->number, 'title' => $w->title, 'place' => $w->place(), 'status_label' => WorkOrder::STATUS_LABELS[$w->status],
                    'overdue' => $w->overdue(), 'technician' => $w->technician?->display_name])->values(),
        ]]);
    }
}
