<?php

namespace Modules\Workflow\Tests\Feature;

use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Facilities\Models\WorkOrder;
use Modules\Workflow\Models\WorkflowInstance;
use Modules\Workflow\Models\WorkflowTemplate;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesCompanies;
use Tests\TestCase;

class WorkSummaryTest extends TestCase
{
    use CreatesCompanies, RefreshDatabase;

    public function test_office_work_is_grouped_by_module_with_approvals_and_queues(): void
    {
        [$company] = $this->createCompany('Alpha', ['modules' => [['slug' => 'hr'], ['slug' => 'admin'], ['slug' => 'facilities']]]);
        setPermissionsTeamId($company->id);
        [$estates, $tech, $nurse] = app(CompanyContext::class)->run($company, function () use ($company) {
            $make = fn (string $role) => tap(User::factory()->create(['company_id' => $company->id]))->assignRole($role);
            [$estates, $tech, $nurse] = [$make('estates-officer'), $make('facility-technician'), $make('employee')];
            foreach (range(1, 3) as $i) {
                WorkOrder::create(['number' => "WO-{$i}", 'category' => 'plumbing', 'title' => "Leak {$i}", 'location' => 'Ward', 'status' => 'open', 'reported_by' => $nurse->id,
                    'due_at' => $i === 1 ? now()->subHour() : now()->addDay(), 'assigned_to' => $i === 3 ? $tech->id : null]);
            }
            WorkOrder::where('number', 'WO-3')->update(['status' => 'assigned']);
            WorkOrder::create(['number' => 'WO-4', 'category' => 'electrical', 'title' => 'Socket', 'location' => 'Office', 'status' => 'done', 'reported_by' => $nurse->id, 'assigned_to' => $tech->id]);
            $role = Role::where('name', 'estates-officer')->value('id');
            WorkflowTemplate::where('process', 'facility-work-cost')->delete();
            $t = WorkflowTemplate::create(['process' => 'facility-work-cost', 'company_branch_id' => null, 'is_active' => true]);
            $t->steps()->create(['step_order' => 1, 'name' => 'Estates', 'approver_type' => 'role', 'role_id' => $role, 'allow_send_back' => true]);
            foreach ([1, 2] as $id) {
                $i = WorkflowInstance::create(['process' => 'facility-work-cost', 'workflow_template_id' => $t->id, 'subject_type' => (new WorkOrder)->getMorphClass(), 'subject_id' => $id,
                    'status' => 'pending', 'current_step_order' => 1, 'initiated_by' => $tech->id]);
                $i->steps()->create(['step_order' => 1, 'name' => 'Estates', 'approver_type' => 'role', 'role_id' => $role, 'status' => 'pending', 'allow_send_back' => true, 'same_branch' => false]);
            }

            return [$estates, $tech, $nurse];
        });
        $this->giveActiveContracts($company);

        $this->actingAs($estates)->getJson('/api/v1/workflow/summary')->assertOk()
            ->assertJsonPath('data.total', 5)->assertJsonCount(1, 'data.groups')
            ->assertJsonPath('data.groups.0.module', 'facilities')->assertJsonPath('data.groups.0.name', 'Facilities')->assertJsonPath('data.groups.0.icon', 'building-gear')
            ->assertJsonPath('data.groups.0.items.0.label', '2 facility repair costs')->assertJsonPath('data.groups.0.items.0.status', 'Waiting for you to act')
            ->assertJsonPath('data.groups.0.items.0.link', '/approvals?process=facility-work-cost')
            ->assertJsonPath('data.groups.0.items.1.label', '2 fault reports')->assertJsonPath('data.groups.0.items.1.status', 'Not yet assigned')
            ->assertJsonPath('data.groups.0.items.2.label', '1 work order');
        $this->actingAs($tech)->getJson('/api/v1/workflow/summary')->assertJsonPath('data.total', 1)->assertJsonPath('data.groups.0.items.0.status', 'Assigned to you');
        $this->actingAs($nurse)->getJson('/api/v1/workflow/summary')->assertJsonPath('data.total', 0)->assertJsonCount(0, 'data.groups')
            ->assertJsonPath('data.mine_total', 1)->assertJsonPath('data.mine.0.items.0.label', '1 fault fixed')->assertJsonPath('data.mine.0.items.0.link', '/self-service/faults');
        $this->actingAs($estates)->getJson('/api/v1/workflow/summary')->assertJsonPath('data.mine_total', 0);

        $estates->notify(new \Modules\Core\Notifications\Notice('Fault reported', 'WO-1', '/facilities/work-orders/1'));
        $estates->notify(new \Modules\Core\Notifications\Notice('Leave approved', 'Your leave', '/self-service/leave'));
        $estates->notify(new \Modules\Core\Notifications\Notice('Audit query', 'Q-1', '/audit/queries', scope: 'self'));
        $estates->notify(new \Modules\Core\Notifications\Notice('Password changed', 'Changed'));
        $rows = collect($this->actingAs($estates)->getJson('/api/v1/me/notifications')->assertJsonPath('meta.unread', 4)->assertJsonPath('meta.unread_self', 3)
            ->assertJsonPath('meta.unread_office', 1)->json('data'))->pluck('scope', 'title');
        $this->assertEquals(['Audit query' => 'self', 'Fault reported' => 'office', 'Leave approved' => 'self', 'Password changed' => 'self'], $rows->sortKeys()->all());
        $this->postJson('/api/v1/me/notifications/read', ['scope' => 'office'])->assertJsonPath('meta.unread_office', 0)->assertJsonPath('meta.unread_self', 3);
    }
}
