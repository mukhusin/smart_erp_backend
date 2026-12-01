<?php

namespace Modules\Facilities;

use Illuminate\Support\ServiceProvider;
use Modules\Facilities\Console\CloseFixedWork;

class FacilitiesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([CloseFixedWork::class]);
        }
    }
}
