<?php

namespace Database\Seeders\Demo;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Carbon;
use Modules\Assets\Models\Asset;
use Modules\Budgeting\Models\BudgetItem;
use Modules\Facilities\Models\Room;
use Modules\Facilities\Models\WorkOrder;

class DemoFacilitiesSeeder
{
    private const ESTATE = [
        ['B1', 'Outpatient block', 'Outpatient block', 2, 2009, [
            ['G', 'OPD-01', 'Reception and records', 'common', 'Medical'], ['G', 'OPD-02', 'Consultation room 1', 'clinic', 'Medical'], ['G', 'OPD-03', 'Consultation room 2', 'clinic', 'Medical'],
            ['G', 'OPD-04', 'Emergency and casualty', 'clinic', 'Nursing'], ['1', 'OPD-11', 'Main pharmacy', 'pharmacy', 'Pharmacy'], ['G', 'OPD-05', 'Public toilets', 'toilet', null]]],
        ['B2', 'Maternity block', 'Maternity wing building', 2, 2016, [
            ['G', 'MAT-01', 'Labour ward', 'ward', 'Nursing'], ['G', 'MAT-02', 'Postnatal ward', 'ward', 'Nursing'], ['1', 'MAT-11', 'Neonatal unit', 'ward', 'Nursing'],
            ['1', 'MAT-12', 'Antenatal clinic', 'clinic', 'Nursing'], ['G', 'MAT-03', 'Sluice room', 'plant', null]]],
        ['B3', 'Theatre and wards block', null, 3, 2012, [
            ['G', 'THE-01', 'Main theatre', 'theatre', 'Nursing'], ['G', 'THE-02', 'Minor theatre', 'theatre', 'Nursing'], ['1', 'WRD-11', 'Medical ward (male)', 'ward', 'Nursing'],
            ['1', 'WRD-12', 'Medical ward (female)', 'ward', 'Nursing'], ['2', 'WRD-21', 'Paediatric ward', 'ward', 'Nursing'], ['G', 'THE-03', 'CSSD', 'plant', 'Nursing']]],
        ['B4', 'Laboratory block', null, 1, 2014, [
            ['G', 'LAB-01', 'Main laboratory', 'laboratory', 'Laboratory'], ['G', 'LAB-02', 'Microbiology laboratory', 'laboratory', 'Laboratory'], ['G', 'LAB-03', 'Sample collection', 'clinic', 'Laboratory']]],
        ['B5', 'Administration block', null, 2, 2005, [
            ['G', 'ADM-01', 'Finance office', 'office', 'Finance'], ['G', 'ADM-02', 'HR office', 'office', 'Human Resources'], ['1', 'ADM-11', 'Boardroom', 'meeting', null],
            ['1', 'ADM-12', 'Director General office', 'office', 'Directorate'], ['G', 'ADM-03', 'Server room', 'plant', 'ICT'], ['G', 'ADM-04', 'Main store', 'store', 'Procurement and Supplies']]],
        ['B6', 'Service block', null, 1, 2005, [
            ['G', 'SRV-01', 'Kitchen', 'kitchen', null], ['G', 'SRV-02', 'Laundry', 'plant', null], ['G', 'SRV-03', 'Generator house', 'plant', null], ['G', 'SRV-04', 'Estates workshop', 'store', 'Estates']]],
    ];

    /** [room code or null, asset name like, category, priority, title, description] */
    private const FAULTS = [
        ['MAT-01', null, 'plumbing', 'urgent', 'Water leaking from the ceiling', 'Water drips onto bed 4 from the ceiling.'],
        ['THE-01', null, 'hvac', 'urgent', 'Theatre air conditioner not cooling', 'Temperature in theatre above 27°C.'],
        ['OPD-02', null, 'electrical', 'normal', 'Socket sparking behind the desk', null],
        ['WRD-11', null, 'carpentry', 'low', 'Broken window latch', 'Window near bed 2 cannot close.'],
        ['LAB-01', null, 'electrical', 'high', 'Power trips when the centrifuge starts', null],
        ['OPD-05', null, 'plumbing', 'high', 'Toilets blocked', 'Two of the three toilets are blocked.'],
        ['SRV-01', null, 'plumbing', 'normal', 'Kitchen sink drain slow', null],
        ['ADM-03', null, 'hvac', 'urgent', 'Server room air conditioner off', 'Room is hot; servers at risk.'],
        ['MAT-02', null, 'electrical', 'normal', 'Lights flickering in the ward', null],
        ['WRD-21', null, 'civil', 'normal', 'Damp patch and peeling paint', 'Wall behind the nurses station.'],
        ['ADM-11', null, 'carpentry', 'low', 'Boardroom chairs broken', 'Three chairs have broken backs.'],
        ['THE-03', null, 'plumbing', 'high', 'No hot water in CSSD', null],
        [null, 'Patient monitor', 'medical_equipment', 'high', 'Patient monitor screen blank', 'Monitor powers on but shows nothing.'],
        [null, 'Ultrasound', 'medical_equipment', 'normal', 'Ultrasound probe cable damaged', null],
        [null, 'Autoclave', 'medical_equipment', 'urgent', 'Autoclave not reaching pressure', 'Sterilisation cycle fails.'],
        ['MAT-11', null, 'electrical', 'urgent', 'Incubator socket has no power', null],
        ['OPD-01', null, 'security', 'normal', 'Records room door lock broken', null],
        ['SRV-02', null, 'electrical', 'normal', 'Laundry dryer not heating', null],
        ['ADM-01', null, 'hvac', 'normal', 'Air conditioner leaking water', null],
        ['WRD-12', null, 'plumbing', 'normal', 'Shower tap leaking', null],
        ['LAB-02', null, 'civil', 'low', 'Cracked floor tiles', null],
        [null, null, 'grounds', 'low', 'Overgrown grass near the car park', null],
        [null, null, 'cleaning', 'high', 'Rats seen near the kitchen store', null],
        ['THE-02', null, 'electrical', 'high', 'Theatre light not working', null],
        ['OPD-04', null, 'carpentry', 'normal', 'Trolley wheel broken', null],
        ['MAT-12', null, 'hvac', 'normal', 'Ceiling fan noisy', null],
        ['ADM-02', null, 'electrical', 'low', 'Tube light off', null],
        ['WRD-11', null, 'plumbing', 'normal', 'Hand washing basin blocked', null],
        ['SRV-03', null, 'electrical', 'high', 'Generator change-over switch faulty', null],
        ['LAB-03', null, 'security', 'low', 'Window grill loose', null],
        ['OPD-11', null, 'hvac', 'high', 'Pharmacy cold room above 8°C', null],
        ['MAT-03', null, 'plumbing', 'normal', 'Sluice drain blocked', null],
        ['WRD-21', null, 'electrical', 'normal', 'Nurse call bell not ringing', null],
        [null, 'Oxygen concentrator', 'medical_equipment', 'high', 'Oxygen concentrator alarm on', null],
        ['ADM-12', null, 'carpentry', 'low', 'Cabinet door off its hinge', null],
        ['THE-01', null, 'civil', 'normal', 'Theatre door closer broken', null],
        ['SRV-01', null, 'electrical', 'normal', 'Cooker hood fan not working', null],
        ['OPD-03', null, 'hvac', 'low', 'Window AC remote missing', null],
        ['MAT-01', null, 'electrical', 'high', 'Delivery room lamp flickering', null],
        ['WRD-12', null, 'civil', 'normal', 'Ceiling board sagging', null],
    ];

    /** Three that need a contractor: [fault index, findings, supplier-ish lines]. */
    private const COSTED = [
        1 => ['Compressor failed; needs replacement by an air-conditioning contractor.', [['labour', 'Contractor labour', 1, 450000], ['parts', 'Compressor 24,000 BTU', 1, 1650000]]],
        9 => ['Roof gutter leak behind the wall; gutter and plaster repair, then repaint.', [['labour', 'Mason and painter', 3, 120000], ['parts', 'Gutter, plaster and paint', 1, 380000]]],
        14 => ['Door gasket and safety valve worn; manufacturer agent to service.', [['labour', 'Biomedical engineer service', 1, 600000], ['parts', 'Gasket and safety valve', 1, 520000]]],
    ];

    public function __construct(private readonly Demo $demo) {}

    public function run(): void
    {
        app(\App\Services\ModuleAccessService::class)->enableModule($this->demo->company->id, 'facilities', null);
        $estates = Department::where('name', 'Estates')->whereNull('parent_id')->first();
        $head = $this->demo->user('assets');
        $head->assignRole('estates-officer');
        $techs = User::whereIn('id', Employee::where('department_id', $estates->id)->whereNotNull('user_id')->where('user_id', '!=', $head->id)->pluck('user_id'))->orderBy('id')->get();
        foreach ($techs as $t) {
            $t->assignRole('facility-technician');
        }
        app(\Modules\Core\Services\AccessService::class)->forget();

        $site = $this->demo->id($this->demo->api('POST', 'facilities/sites', ['name' => 'Main hospital campus', 'address' => 'Plot 12, Mikocheni, Dar es Salaam',
            'company_branch_id' => $head->company_branch_id], 'assets'));
        $this->demo->api('POST', 'facilities/sites', ['name' => 'Staff housing', 'address' => 'Mbezi Beach'], 'assets');
        $rooms = [];
        $buildings = [];
        foreach (self::ESTATE as [$code, $name, $asset, $floors, $year, $list]) {
            $assetId = $asset ? Asset::where('asset_class', 'building')->where('name', $asset)->value('id') : null;
            $b = $this->demo->id($this->demo->api('POST', 'facilities/buildings', ['facility_site_id' => $site, 'code' => $code, 'name' => $name, 'asset_id' => $assetId, 'floors' => $floors,
                'year_built' => $year], 'assets'));
            $buildings[$code] = $b;
            foreach ($list as [$floor, $rc, $rn, $type, $dept]) {
                $rooms[$rc] = $this->demo->id($this->demo->api('POST', 'facilities/rooms', ['facility_building_id' => $b, 'floor' => $floor, 'code' => $rc, 'name' => $rn, 'type' => $type,
                    'department_id' => $dept ? Department::where('name', $dept)->whereNull('parent_id')->value('id') : null], 'assets'));
            }
        }

        $reporters = User::whereIn('id', Employee::whereNotNull('user_id')->whereNotIn('department_id', [$estates->id])->pluck('user_id'))->where('is_active', true)->orderBy('id')->get();
        $byDept = fn (?int $dept) => $dept ? $reporters->filter(fn ($u) => $u->employee?->department_id === $dept)->values() : collect();
        $item = BudgetItem::where('department_id', $estates->id)->whereHas('account', fn ($q) => $q->where('code', '5330'))->orderBy('id')->value('id');
        $supplier = \Modules\Procurement\Models\Supplier::orderBy('id')->value('id');
        $n = count(self::FAULTS);
        foreach (self::FAULTS as $i => [$room, $assetLike, $category, $priority, $title, $description]) {
            $roomModel = $room ? Room::find($rooms[$room] ?? 0) : null;
            $pool = $byDept($roomModel?->department_id);
            $reporter = ($pool->isNotEmpty() ? $pool : $reporters)[$i % max(1, ($pool->isNotEmpty() ? $pool : $reporters)->count())];
            $asset = $assetLike ? Asset::where('name', 'like', "%{$assetLike}%")->orderBy('id')->first() : null;
            $body = ['title' => $title, 'description' => $description, 'category' => $category, 'priority' => $priority, 'facility_room_id' => $roomModel?->id, 'asset_id' => $asset?->id,
                'location' => ! $roomModel && ! $asset ? ($category === 'grounds' ? 'Car park and gardens' : 'Kitchen store, service block') : null];
            $id = $this->demo->id($this->demo->api('POST', 'facilities/work-orders', $body, $reporter));
            if (! $id) {
                continue;
            }
            $tech = $techs[$i % max(1, $techs->count())] ?? $head;
            $age = (int) round(85 - $i * 85 / $n);
            $stage = match (true) { $i >= $n - 3 => 'open', $i >= $n - 6 => 'assigned', $i >= $n - 9 => 'in_progress', $i >= $n - 12 => 'done', default => 'closed' };
            if (isset(self::COSTED[$i])) {
                $stage = $i === 14 ? 'costing' : 'closed';
            }
            if ($stage !== 'open') {
                $this->demo->api('POST', "facilities/work-orders/{$id}/assign", ['assigned_to' => $tech->id], 'assets');
            }
            if (in_array($stage, ['in_progress', 'done', 'closed', 'costing'], true)) {
                $this->demo->api('POST', "facilities/work-orders/{$id}/start", [], $tech);
            }
            if (isset(self::COSTED[$i]) && $item) {
                [$findings, $lines] = self::COSTED[$i];
                $this->demo->api('POST', "facilities/work-orders/{$id}/quote", ['findings' => $findings, 'supplier_id' => $supplier, 'department_id' => $estates->id, 'budget_item_id' => $item,
                    'lines' => array_map(fn ($l) => ['kind' => $l[0], 'description' => $l[1], 'quantity' => $l[2], 'unit_cost' => $l[3]], $lines)], $tech);
                if ($stage !== 'costing') {
                    $this->demo->settle('facility-work-cost', fn ($inst) => $inst->subject_id !== $id);
                }
            }
            $cost = isset(self::COSTED[$i]) ? array_sum(array_map(fn ($l) => $l[2] * $l[3], self::COSTED[$i][1])) : null;
            if (in_array($stage, ['done', 'closed'], true)) {
                $this->demo->api('POST', "facilities/work-orders/{$id}/complete", ['completion_notes' => $this->fix($category), 'labour_hours' => 1 + $i % 5, 'contractor_cost' => $cost,
                    'invoice_reference' => $cost ? 'INV-'.(4100 + $i) : null], $tech);
            }
            if ($stage === 'closed') {
                $this->demo->api('POST', "facilities/work-orders/{$id}/confirm", $i % 9 === 4 ? ['fixed' => false, 'feedback' => 'Still not working properly.'] : ['fixed' => true, 'rating' => [5, 4, 4, 3, 5][$i % 5]], $reporter);
                if ($i % 9 === 4) {
                    $this->demo->api('POST', "facilities/work-orders/{$id}/complete", ['completion_notes' => 'Second visit: '.$this->fix($category), 'contractor_cost' => $cost], $tech);
                    $this->demo->api('POST', "facilities/work-orders/{$id}/confirm", ['fixed' => true, 'rating' => 3], $reporter);
                }
            }
            $this->backdate($id, $age, $stage, $priority, $i);
        }
    }

    private function fix(string $category): string
    {
        return ['electrical' => 'Faulty wiring replaced and tested.', 'plumbing' => 'Pipe and fittings replaced; no more leaks.', 'hvac' => 'Unit serviced, gas topped up, cooling restored.',
            'civil' => 'Area repaired and repainted.', 'carpentry' => 'Repaired and refitted.', 'medical_equipment' => 'Serviced and calibrated; working.', 'cleaning' => 'Area treated and cleaned.',
            'security' => 'Lock replaced and keys handed over.', 'grounds' => 'Grass cut and area cleared.'][$category] ?? 'Fixed.';
    }

    private function backdate(int $id, int $age, string $stage, string $priority, int $i): void
    {
        $w = WorkOrder::find($id);
        $created = Carbon::parse('2026-11-27 08:00')->subDays($age)->setTime(7 + $i % 9, ($i * 13) % 60);
        $hours = WorkOrder::hoursFor($priority);
        $took = (int) round($hours * [0.3, 0.6, 0.8, 1.4, 0.5, 0.9, 2.1][$i % 7]);
        $fields = ['created_at' => $created, 'due_at' => $created->copy()->addHours($hours)];
        if ($w->assigned_at) {
            $fields['assigned_at'] = $created->copy()->addMinutes(40 + $i * 7 % 90);
        }
        if ($w->started_at) {
            $fields['started_at'] = $created->copy()->addMinutes(90 + $i * 11 % 120);
        }
        if ($w->completed_at) {
            $fields['completed_at'] = $created->copy()->addHours(max(1, $took));
        }
        if ($w->closed_at) {
            $fields['closed_at'] = $created->copy()->addHours(max(2, $took + 6));
        }
        if (in_array($stage, ['done'], true)) {
            $fields['completed_at'] = Carbon::parse('2026-11-26 10:00')->subHours($i);
            $fields['created_at'] = $fields['completed_at']->copy()->subHours($took + 2);
            $fields['due_at'] = $fields['created_at']->copy()->addHours($hours);
        }
        if (in_array($stage, ['open', 'assigned', 'in_progress', 'costing'], true)) {
            $fields['created_at'] = Carbon::parse('2026-11-27 07:00')->subHours(3 + ($i % 6) * 9);
            $fields['due_at'] = $fields['created_at']->copy()->addHours($hours);
            foreach (['assigned_at', 'started_at'] as $f) {
                if (isset($fields[$f])) {
                    $fields[$f] = $fields['created_at']->copy()->addMinutes($f === 'assigned_at' ? 30 : 75);
                }
            }
        }
        WorkOrder::whereKey($id)->update($fields);
    }
}
