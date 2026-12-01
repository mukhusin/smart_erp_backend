<?php

namespace Modules\Facilities\Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\AccountingSetting;
use Modules\Accounting\Services\FiscalCalendar;
use Modules\Budgeting\Models\Budget;
use Modules\Budgeting\Models\BudgetItem;
use Modules\Budgeting\Services\BudgetService;
use Modules\Facilities\Models\WorkOrder;
use Modules\Procurement\Models\PurchaseRequisition;
use Modules\Workflow\Models\WorkflowInstance;
use Modules\Workflow\Models\WorkflowTemplate;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesCompanies;
use Tests\TestCase;

class WorkOrderTest extends TestCase
{
    use CreatesCompanies, RefreshDatabase;

    public function test_fault_is_reported_assigned_costed_fixed_and_confirmed(): void
    {
        Storage::fake('local');
        $this->travelTo('2026-11-18 09:00:00');
        [$company] = $this->createCompany('Alpha', ['modules' => array_map(fn ($s) => ['slug' => $s], ['hr', 'admin', 'facilities', 'accounting', 'budgeting', 'procurement', 'inventory'])]);
        setPermissionsTeamId($company->id);
        [$estates, $tech, $nurse, $other, $approver, $dept, $item] = app(CompanyContext::class)->run($company, function () use ($company) {
            $this->assertTrue(WorkflowTemplate::where('process', 'facility-work-cost')->exists());
            Role::findOrCreate('cost-approver', 'web')->syncPermissions(['self-service.use']);
            $make = fn (string $role) => tap(User::factory()->create(['company_id' => $company->id]))->assignRole($role);
            [$estates, $tech, $nurse, $other, $approver] = [$make('estates-officer'), $make('facility-technician'), $make('employee'), $make('employee'), $make('cost-approver')];
            $dept = Department::create(['name' => 'Estates', 'is_active' => true])->id;
            Employee::create(['employee_no' => 'T1', 'fname' => 'Fundi', 'lname' => 'X', 'gender' => 'Male', 'department_id' => $dept, 'user_id' => $tech->id, 'employment_status' => 'confirmed']);
            $year = app(FiscalCalendar::class)->createYear('2026-07-01');
            $acc = Account::create(['code' => '5330', 'name' => 'Building maintenance', 'type' => 'expense', 'is_postable' => true, 'is_budgetable' => true, 'is_active' => true]);
            AccountingSetting::current()->fill(['budget_release' => 'none', 'budget_control' => 'warn'])->save();
            $budget = Budget::create(['fiscal_year_id' => $year->id, 'title' => 'Budget', 'phasing' => 'quarter', 'status' => 'approved', 'created_by' => $estates->id]);
            $item = BudgetItem::create(['budget_id' => $budget->id, 'department_id' => $dept, 'account_id' => $acc->id, 'description' => 'Repairs', 'quantity' => 1, 'unit_cost' => 9000000,
                'original_amount' => 9000000, 'revised_amount' => 9000000])->id;
            app(BudgetService::class)->record($item, 'approved', 9000000, $budget, 'Approved');
            WorkflowTemplate::where('process', 'facility-work-cost')->delete();
            WorkflowTemplate::create(['process' => 'facility-work-cost', 'company_branch_id' => null, 'is_active' => true])
                ->steps()->create(['step_order' => 1, 'name' => 'Cost approver', 'approver_type' => 'role', 'role_id' => Role::where('name', 'cost-approver')->value('id'), 'allow_send_back' => true]);
            WorkflowTemplate::where('process', 'purchase-requisition')->delete();

            return [$estates, $tech, $nurse, $other, $approver, $dept, $item];
        });
        $this->giveActiveContracts($company);

        $site = $this->actingAs($estates)->postJson('/api/v1/facilities/sites', ['name' => 'Main campus'])->assertCreated()->json('data.id');
        $building = $this->postJson('/api/v1/facilities/buildings', ['facility_site_id' => $site, 'code' => 'B1', 'name' => 'Maternity block', 'floors' => 2])->assertCreated()->json('data.id');
        $room = $this->postJson('/api/v1/facilities/rooms', ['facility_building_id' => $building, 'floor' => '1', 'name' => 'Labour ward', 'type' => 'ward', 'department_id' => $dept])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/facilities/rooms', ['facility_building_id' => $building, 'name' => 'X', 'type' => 'castle'])->assertUnprocessable()->assertJsonValidationErrors(['type']);
        $this->actingAs($nurse)->postJson('/api/v1/facilities/sites', ['name' => 'Nope'])->assertForbidden();

        $this->postJson('/api/v1/facilities/work-orders', ['title' => 'Leak', 'category' => 'plumbing'])->assertUnprocessable()->assertJsonValidationErrors(['facility_room_id']);
        $id = $this->post('/api/v1/facilities/work-orders', ['title' => 'Water leaking from ceiling', 'category' => 'plumbing', 'priority' => 'urgent', 'facility_room_id' => $room,
            'photos' => [UploadedFile::fake()->image('leak.jpg')]], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $this->getJson("/api/v1/facilities/work-orders/{$id}")->assertOk()->assertJsonPath('data.place', 'Labour ward, floor 1 · B1 Maternity block')
            ->assertJsonPath('data.due_at', '2026-11-18T13:00:00+03:00')->assertJsonPath('data.photos.0.name', 'leak.jpg')->assertJsonPath('data.can.cancel', true);
        $this->assertSame(1, $estates->notifications()->count());
        $this->actingAs($other)->getJson("/api/v1/facilities/work-orders/{$id}")->assertForbidden();
        $this->getJson('/api/v1/facilities/work-orders')->assertJsonCount(0, 'data');

        $this->actingAs($tech)->getJson('/api/v1/facilities/work-orders')->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/facilities/work-orders/{$id}/assign", ['assigned_to' => $tech->id])->assertForbidden();
        $this->actingAs($estates)->postJson("/api/v1/facilities/work-orders/{$id}/assign", ['assigned_to' => $nurse->id])->assertUnprocessable();
        $this->postJson("/api/v1/facilities/work-orders/{$id}/assign", ['assigned_to' => $tech->id, 'priority' => 'high'])->assertOk()->assertJsonPath('data.status', 'assigned');
        $this->getJson("/api/v1/facilities/work-orders/{$id}")->assertJsonPath('data.due_at', '2026-11-19T09:00:00+03:00');
        $this->assertSame(1, $tech->notifications()->count());

        $this->actingAs($tech)->postJson("/api/v1/facilities/work-orders/{$id}/start")->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->postJson("/api/v1/facilities/work-orders/{$id}/quote", ['findings' => 'Burst pipe above ceiling; needs plumber and ceiling boards', 'department_id' => $dept, 'budget_item_id' => $item,
            'lines' => [['kind' => 'labour', 'description' => 'Plumber', 'quantity' => 1, 'unit_cost' => 350000], ['kind' => 'parts', 'description' => 'Ceiling boards', 'quantity' => 6, 'unit_cost' => 25000]]])
            ->assertOk()->assertJsonPath('data.status', 'costing');
        $wf = app(CompanyContext::class)->run($company, fn () => WorkflowInstance::where('process', 'facility-work-cost')->value('id'));
        $this->actingAs($approver)->getJson("/api/v1/facilities/work-orders/{$id}")->assertOk()->assertJsonPath('data.estimate', 500000);
        $this->postJson("/api/v1/workflow/requests/{$wf}/approve")->assertOk();
        $pr = app(CompanyContext::class)->run($company, fn () => PurchaseRequisition::first());
        $this->assertSame(500000.0, (float) $pr->lines()->sum(\Illuminate\Support\Facades\DB::raw('quantity * estimated_unit_cost')));
        $this->actingAs($tech)->getJson("/api/v1/facilities/work-orders/{$id}")->assertJsonPath('data.status', 'in_progress')->assertJsonPath('data.requisition.number', $pr->number)
            ->assertJsonPath('data.can.quote', false);

        $this->postJson("/api/v1/facilities/work-orders/{$id}/complete", ['completion_notes' => 'Pipe replaced, ceiling fixed', 'labour_hours' => 5, 'contractor_cost' => 480000])
            ->assertOk()->assertJsonPath('data.status', 'done');
        $this->actingAs($nurse)->postJson("/api/v1/facilities/work-orders/{$id}/confirm", ['fixed' => false])->assertUnprocessable()->assertJsonValidationErrors(['feedback']);
        $this->postJson("/api/v1/facilities/work-orders/{$id}/confirm", ['fixed' => false, 'feedback' => 'Still dripping'])->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->assertTrue($tech->notifications()->where('data->title', 'Fault not fixed')->exists());
        $this->actingAs($tech)->postJson("/api/v1/facilities/work-orders/{$id}/complete", ['completion_notes' => 'Joint resealed', 'contractor_cost' => 480000])->assertOk();
        $this->actingAs($nurse)->postJson("/api/v1/facilities/work-orders/{$id}/confirm", ['fixed' => true, 'rating' => 4])->assertOk()->assertJsonPath('data.status', 'closed');
        $this->getJson("/api/v1/facilities/work-orders/{$id}")->assertJsonPath('data.reopened', 1)->assertJsonPath('data.total_cost', 480000);

        $late = $this->postJson('/api/v1/facilities/work-orders', ['title' => 'Socket sparking', 'category' => 'electrical', 'facility_building_id' => $building])->json('data.id');
        $this->actingAs($tech)->postJson("/api/v1/facilities/work-orders/{$late}/complete", ['completion_notes' => 'Socket replaced'])->assertOk()->assertJsonPath('data.status', 'done');
        $this->travel(4)->days();
        $this->artisan('facilities:close-fixed')->assertSuccessful();
        $this->actingAs($nurse)->getJson("/api/v1/facilities/work-orders/{$late}")->assertJsonPath('data.status', 'closed');

        $this->actingAs($estates)->getJson('/api/v1/facilities/dashboard')->assertOk()->assertJsonPath('data.open', 0)->assertJsonPath('data.satisfaction', 4)
            ->assertJsonPath('data.cost_by_building.0.contractor', 480000);
        $this->getJson('/api/v1/facilities/estate')->assertOk()->assertJsonPath('data.0.buildings.0.rooms.0.type_label', 'Ward');
        $this->assertSame(2, app(CompanyContext::class)->run($company, fn () => WorkOrder::where('status', 'closed')->count()));
    }

    public function test_materials_come_from_a_store_request_and_issues_add_to_the_cost(): void
    {
        $this->travelTo('2026-11-18 09:00:00');
        [$company] = $this->createCompany('Alpha', ['modules' => array_map(fn ($s) => ['slug' => $s], ['hr', 'admin', 'facilities', 'inventory'])]);
        setPermissionsTeamId($company->id);
        [$tech, $store, $bulb, $dept] = app(CompanyContext::class)->run($company, function () use ($company) {
            $tech = tap(User::factory()->create(['company_id' => $company->id]))->assignRole('facility-technician');
            $dept = Department::create(['name' => 'Estates', 'is_active' => true])->id;
            Employee::create(['employee_no' => 'T1', 'fname' => 'Fundi', 'lname' => 'X', 'gender' => 'Male', 'department_id' => $dept, 'user_id' => $tech->id, 'employment_status' => 'confirmed']);
            $unit = \Modules\Inventory\Models\Unit::create(['code' => 'PC', 'name' => 'Piece']);
            $cat = \Modules\Inventory\Models\ItemCategory::create(['code' => 'ELE', 'name' => 'Electrical', 'type' => 'store']);
            $bulb = \Modules\Inventory\Models\Item::create(['code' => 'ELE-0001', 'name' => 'LED tube', 'item_category_id' => $cat->id, 'type' => 'store', 'use' => 'internal', 'unit_id' => $unit->id]);
            $store = \Modules\Inventory\Models\Store::create(['code' => 'MAIN', 'name' => 'Main store', 'kind' => 'main']);

            return [$tech, $store->id, $bulb->id, $dept];
        });
        $this->giveActiveContracts($company);

        $id = $this->actingAs($tech)->postJson('/api/v1/facilities/work-orders', ['title' => 'Corridor lights off', 'category' => 'electrical', 'location' => 'OPD corridor'])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/facilities/work-orders/{$id}/parts", ['store_id' => $store, 'lines' => [['item_id' => $bulb, 'quantity' => 4]]])->assertOk()->assertJsonPath('data.status', 'in_progress');
        $show = $this->getJson("/api/v1/facilities/work-orders/{$id}")->assertJsonCount(1, 'data.store_requests')->assertJsonPath('data.parts_cost', 0);
        $req = app(CompanyContext::class)->run($company, fn () => \Modules\Inventory\Models\StoreRequisition::first());
        $this->assertSame($dept, $req->department_id);
        $this->assertStringStartsWith($show->json('data.number'), $req->purpose);
        app(CompanyContext::class)->run($company, fn () => \Modules\Inventory\Models\StockDocument::create(['number' => 'ISS-1', 'kind' => 'issue', 'store_id' => $store, 'store_requisition_id' => $req->id,
            'department_id' => $dept, 'date' => '2026-11-18', 'status' => 'posted', 'value' => 36000, 'created_by' => $tech->id]));
        $this->getJson("/api/v1/facilities/work-orders/{$id}")->assertJsonPath('data.parts_cost', 36000)->assertJsonPath('data.total_cost', 36000);
        $this->postJson("/api/v1/facilities/work-orders/{$id}/complete", ['completion_notes' => 'Four tubes replaced'])->assertOk()->assertJsonPath('data.status', 'closed');
        $this->getJson('/api/v1/facilities/dashboard')->assertOk()->assertJsonPath('data.cost_by_building.0.building', 'No building')->assertJsonPath('data.cost_by_building.0.parts', 36000);
    }
}
