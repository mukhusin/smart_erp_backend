<?php

namespace Modules\Facilities\Console;

use App\Models\Company;
use App\Services\CompanyContext;
use Illuminate\Console\Command;
use Modules\Facilities\Actions\ManageWorkOrders;

class CloseFixedWork extends Command
{
    protected $signature = 'facilities:close-fixed';

    protected $description = 'Close fixed work orders the requester has not confirmed within the confirmation days';

    public function handle(CompanyContext $context): int
    {
        $closed = 0;
        foreach (Company::pluck('id') as $id) {
            $closed += $context->run($id, fn () => app(ManageWorkOrders::class)->autoClose());
        }
        $this->info("Closed {$closed} work order(s).");

        return self::SUCCESS;
    }
}
