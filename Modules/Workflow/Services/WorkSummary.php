<?php

namespace Modules\Workflow\Services;

use App\Models\ErpModule;
use App\Models\User;
use App\Services\ModuleAccessService;
use Illuminate\Support\Str;
use Modules\Workflow\Contracts\WorkQueue;
use Modules\Workflow\Models\WorkflowInstance;

/** What waits for the user, grouped by module: for their office (approval steps and role queues) and for them personally. */
class WorkSummary
{
    /** @var list<class-string<WorkQueue>> */
    public const QUEUES = [
        \Modules\Payments\Workflow\PaymentsQueue::class,
        \Modules\Procurement\Workflow\ProcurementQueue::class,
        \Modules\Inventory\Workflow\InventoryQueue::class,
        \Modules\Fleet\Workflow\FleetQueue::class,
        \Modules\Facilities\Workflow\FacilitiesQueue::class,
    ];

    public function __construct(private readonly WorkflowEngine $engine, private readonly WorkflowCatalog $catalog, private readonly ModuleAccessService $modules) {}

    /** @return array{total: int, groups: list<array{module: string, name: string, icon: string, color: string, items: list<array{key: string, count: int, label: string, status: string, link: string}>}>, mine_total: int, mine: list<array{module: string, name: string, icon: string, color: string, items: list<array{key: string, count: int, label: string, status: string, link: string}>}>} */
    public function for(User $user): array
    {
        $open = $this->modules->allForDashboard()->filter(fn ($m) => $m->has_access)->pluck('slug')->flip();
        $office = [];
        $mine = [];
        foreach ($this->engine->inbox($user)->groupBy('process') as $process => $list) {
            $p = $this->catalog->has($process) ? $this->catalog->get($process) : null;
            $name = lcfirst($p?->name() ?? Str::headline($process));
            $office[] = ['module' => $p?->module() ?? 'workflow', 'key' => "approve:{$process}", 'count' => $list->count(), 'one' => $name, 'many' => Str::plural($name),
                'status' => 'Waiting for you to act', 'link' => "/approvals?process={$process}"];
        }
        foreach (self::QUEUES as $class) {
            $queue = app($class);
            if (! $open->has($queue->module())) {
                continue;
            }
            foreach ($queue->items($user) as $item) {
                $office[] = ['module' => $queue->module()] + $item;
            }
            foreach ($queue->mine($user) as $item) {
                $mine[] = ['module' => $queue->module()] + $item;
            }
        }
        [$officeGroups, $officeTotal] = $this->group($office);
        [$mineGroups, $mineTotal] = $this->group($mine);

        return ['total' => $officeTotal, 'groups' => $officeGroups, 'mine_total' => $mineTotal, 'mine' => $mineGroups];
    }

    /** @return array{0: list<array<string, mixed>>, 1: int} */
    private function group(array $rows): array
    {
        $meta = ErpModule::whereIn('slug', collect($rows)->pluck('module')->unique())->get(['slug', 'name', 'icon', 'color', 'sort_order'])->keyBy('slug');
        $groups = collect($rows)->filter(fn ($r) => $r['count'] > 0)->groupBy('module')->map(fn ($items, $module) => [
            'module' => $module, 'name' => $meta[$module]->name ?? Str::headline($module), 'icon' => Str::after($meta[$module]->icon ?? 'bi-inbox', 'bi-'), 'color' => $meta[$module]->color ?? 'primary',
            'sort' => $meta[$module]->sort_order ?? 999,
            'items' => $items->map(fn ($r) => ['key' => $r['key'], 'count' => $r['count'], 'label' => $r['count'].' '.__($r['count'] === 1 ? $r['one'] : $r['many']),
                'status' => __($r['status']), 'link' => $r['link']])->values()->all(),
        ])->sortBy('sort')->map(fn ($g) => collect($g)->except('sort')->all())->values();

        return [$groups->all(), (int) $groups->sum(fn ($g) => array_sum(array_column($g['items'], 'count')))];
    }
}
