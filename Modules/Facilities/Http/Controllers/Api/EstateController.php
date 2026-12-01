<?php

namespace Modules\Facilities\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CompanyBranch;
use App\Models\Department;
use App\Services\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Assets\Models\Asset;
use Modules\Facilities\Models\Building;
use Modules\Facilities\Models\Room;
use Modules\Facilities\Models\Site;
use Modules\Facilities\Models\WorkOrder;
use Modules\Facilities\Models\WorkOrderLine;
use Modules\Facilities\Support\FacilityAccess;
use Modules\Inventory\Models\Store;
use Modules\Procurement\Models\Supplier;

/**
 * @tags Facilities: estate
 */
class EstateController extends Controller
{
    public function __construct(private readonly FacilityAccess $access) {}

    /**
     * Everything the forms need. Technicians, stores and suppliers only for facilities staff.
     *
     * @response array{data: array{sites: list<array{id: int, name: string}>, buildings: list<array{id: int, site_id: int, label: string, floors: int}>, rooms: list<array{id: int, building_id: int, label: string, department_id: int|null}>, assets: list<array{id: int, label: string}>, building_assets: list<array{id: int, label: string}>, categories: list<array{value: string, label: string}>, priorities: list<array{value: string, label: string, hours: int}>, room_types: list<array{value: string, label: string}>, statuses: list<array{value: string, label: string}>, line_kinds: list<array{value: string, label: string}>, departments: list<array{id: int, name: string}>, branches: list<array{id: int, name: string}>, technicians: list<array{id: int, name: string}>, stores: list<array{id: int, name: string}>, suppliers: list<array{id: int, name: string}>}}
     */
    public function lookups(Request $request): JsonResponse
    {
        $user = $request->user();
        $staff = $this->access->works($user) || $this->access->sees($user);
        $opt = fn (array $a) => collect($a)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values();
        $dept = $user->employee?->department_id;

        return response()->json(['data' => [
            'sites' => Site::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'buildings' => Building::where('is_active', true)->orderBy('name')->get()->map(fn (Building $b) => ['id' => $b->id, 'site_id' => $b->facility_site_id, 'label' => $b->label(), 'floors' => $b->floors])->values(),
            'rooms' => Room::where('is_active', true)->orderBy('facility_building_id')->orderBy('floor')->orderBy('name')->get()
                ->map(fn (Room $r) => ['id' => $r->id, 'building_id' => $r->facility_building_id, 'label' => $r->label(), 'department_id' => $r->department_id])->values(),
            'assets' => class_exists(Asset::class) ? Asset::where('status', '!=', 'disposed')->whereNotIn('asset_class', ['land', 'building', 'road', 'software'])
                ->when(! $staff, fn ($q) => $q->where(fn ($q) => $q->where('employee_id', $user->employee?->id ?? 0)->orWhere('department_id', $dept ?? 0)))
                ->orderBy('number')->limit(1000)->get(['id', 'number', 'name'])->map(fn ($a) => ['id' => $a->id, 'label' => "{$a->number} {$a->name}"])->values() : [],
            'building_assets' => $this->access->manages($user) && class_exists(Asset::class) ? Asset::where('asset_class', 'building')->where('status', '!=', 'disposed')->orderBy('number')->get(['id', 'number', 'name'])
                ->map(fn ($a) => ['id' => $a->id, 'label' => "{$a->number} {$a->name}"])->values() : [],
            'categories' => $opt(WorkOrder::CATEGORIES),
            'priorities' => collect(WorkOrder::PRIORITIES)->map(fn ($p, $v) => ['value' => $v, 'label' => $p[0], 'hours' => $p[1]])->values(),
            'room_types' => $opt(Room::TYPES), 'statuses' => $opt(WorkOrder::STATUS_LABELS), 'line_kinds' => $opt(WorkOrderLine::KINDS),
            'departments' => Department::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'branches' => CompanyBranch::orderBy('name')->get(['id', 'name']),
            'technicians' => $staff ? $this->access->technicians()->map(fn ($u) => ['id' => $u->id, 'name' => $u->display_name])->sortBy('name')->values() : [],
            'stores' => $staff && class_exists(Store::class) ? Store::where('is_active', true)->orderBy('name')->get(['id', 'name']) : [],
            'suppliers' => $staff && class_exists(Supplier::class) ? Supplier::where('is_active', true)->orderBy('name')->limit(1000)->get(['id', 'name']) : [],
        ]]);
    }

    /**
     * The estate: sites with their buildings and rooms, and open work per building.
     *
     * @response array{data: list<array{id: int, name: string, address: string|null, company_branch_id: int|null, branch: string|null, is_active: bool, buildings: list<array{id: int, code: string|null, name: string, label: string, asset_id: int|null, asset: string|null, floors: int, year_built: int|null, notes: string|null, is_active: bool, open_work: int, rooms: list<array{id: int, floor: string|null, code: string|null, name: string, label: string, type: string, type_label: string, department_id: int|null, department: string|null, capacity: int|null, is_active: bool}>}>}>}
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless($this->access->sees($request->user()) || $this->access->works($request->user()), 403);
        $open = WorkOrder::whereIn('status', WorkOrder::OPEN)->groupBy('facility_building_id')->pluck(DB::raw('count(*)'), 'facility_building_id');

        return response()->json(['data' => Site::with(['branch', 'buildings.asset', 'buildings.rooms.department'])->orderBy('name')->get()->map(fn (Site $s) => [
            'id' => $s->id, 'name' => $s->name, 'address' => $s->address, 'company_branch_id' => $s->company_branch_id, 'branch' => $s->branch?->name, 'is_active' => $s->is_active,
            'buildings' => $s->buildings->map(fn (Building $b) => ['id' => $b->id, 'code' => $b->code, 'name' => $b->name, 'label' => $b->label(), 'asset_id' => $b->asset_id,
                'asset' => $b->asset ? "{$b->asset->number} {$b->asset->name}" : null, 'floors' => $b->floors, 'year_built' => $b->year_built, 'notes' => $b->notes, 'is_active' => $b->is_active,
                'open_work' => (int) ($open[$b->id] ?? 0),
                'rooms' => $b->rooms->map(fn (Room $r) => ['id' => $r->id, 'floor' => $r->floor, 'code' => $r->code, 'name' => $r->name, 'label' => $r->label(), 'type' => $r->type,
                    'type_label' => Room::TYPES[$r->type] ?? $r->type, 'department_id' => $r->department_id, 'department' => $r->department?->name, 'capacity' => $r->capacity, 'is_active' => $r->is_active])->values(),
            ])->values(),
        ])->values()]);
    }

    /** @response array{data: array{id: int}} */
    public function storeSite(Request $request): JsonResponse
    {
        abort_unless($this->access->manages($request->user()), 403);

        return response()->json(['data' => ['id' => Site::create($this->siteData($request))->id]], 201);
    }

    /** @response array{data: array{id: int}} */
    public function updateSite(Request $request, Site $site): JsonResponse
    {
        abort_unless($this->access->manages($request->user()), 403);
        $site->update($this->siteData($request));

        return response()->json(['data' => ['id' => $site->id]]);
    }

    /** @response array{data: array{id: int}} */
    public function storeBuilding(Request $request): JsonResponse
    {
        abort_unless($this->access->manages($request->user()), 403);

        return response()->json(['data' => ['id' => Building::create($this->buildingData($request))->id]], 201);
    }

    /** @response array{data: array{id: int}} */
    public function updateBuilding(Request $request, Building $building): JsonResponse
    {
        abort_unless($this->access->manages($request->user()), 403);
        $building->update($this->buildingData($request));

        return response()->json(['data' => ['id' => $building->id]]);
    }

    /** @response array{data: array{id: int}} */
    public function storeRoom(Request $request): JsonResponse
    {
        abort_unless($this->access->manages($request->user()), 403);

        return response()->json(['data' => ['id' => Room::create($this->roomData($request))->id]], 201);
    }

    /** @response array{data: array{id: int}} */
    public function updateRoom(Request $request, Room $room): JsonResponse
    {
        abort_unless($this->access->manages($request->user()), 403);
        $room->update($this->roomData($request));

        return response()->json(['data' => ['id' => $room->id]]);
    }

    private function siteData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'company_branch_id' => ['nullable', 'integer', Rule::exists('company_branches', 'id')->where('company_id', app(CompanyContext::class)->id())],
            'is_active' => ['nullable', 'boolean'],
        ]) + ['is_active' => true];
    }

    private function buildingData(Request $request): array
    {
        $company = app(CompanyContext::class)->id();

        return $request->validate([
            'facility_site_id' => ['required', 'integer', Rule::exists('facility_sites', 'id')->where('company_id', $company)],
            'code' => ['nullable', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:150'],
            /** The building in the fixed asset register. */
            'asset_id' => ['nullable', 'integer', Rule::exists('assets', 'id')->where('company_id', $company)],
            'floors' => ['nullable', 'integer', 'min:1', 'max:200'],
            'year_built' => ['nullable', 'integer', 'min:1800', 'max:2100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ]) + ['floors' => 1, 'is_active' => true];
    }

    private function roomData(Request $request): array
    {
        $company = app(CompanyContext::class)->id();

        return $request->validate([
            'facility_building_id' => ['required', 'integer', Rule::exists('facility_buildings', 'id')->where('company_id', $company)],
            'floor' => ['nullable', 'string', 'max:20'],
            'code' => ['nullable', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(array_keys(Room::TYPES))],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('company_id', $company)],
            'capacity' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'is_active' => ['nullable', 'boolean'],
        ]) + ['is_active' => true];
    }
}
