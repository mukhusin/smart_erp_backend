<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ── ERP Scheduled Commands ────────────────────────────────────────────────────
Schedule::command('contract:status')->everyTwoHours()
    ->appendOutputTo(storage_path('logs/contract-status.log'));

Schedule::command('hr:salary-adjustments')->dailyAt('00:30')
    ->appendOutputTo(storage_path('logs/salary-adjustments.log'));

Schedule::command('hr:contract-reminders')->dailyAt('08:30')
    ->appendOutputTo(storage_path('logs/contract-reminders.log'));

Schedule::command('leave:status')->everyFourHours()
    ->appendOutputTo(storage_path('logs/leave-status.log'));

Schedule::command('attendance:push-staff')->dailyAt('01:30');

Schedule::command('attendance:sync')->everyThirtyMinutes()->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/attendance-sync.log'));

Schedule::command('allowance:generate')->dailyAt('23:30')
    ->appendOutputTo(storage_path('logs/allowance-generate.log'));

Schedule::command('tasks:daily')->dailyAt('06:00')
    ->appendOutputTo(storage_path('logs/tasks-daily.log'));

Schedule::command('budget:check-balances')->dailyAt('05:30')
    ->appendOutputTo(storage_path('logs/budget-check.log'));

Schedule::command('inventory:alerts')->dailyAt('06:30');

Schedule::command('assets:daily')->dailyAt('05:30');

Schedule::command('procurement:daily')->dailyAt('06:00');

Schedule::command('audit:daily')->dailyAt('00:15');

Schedule::command('hr:send-messages')->everyMinute()->withoutOverlapping();
// Cron entry: * * * * * php /path/to/smart-erp/artisan schedule:run >> /dev/null 2>&1

Schedule::command('payments:imprest-reminders')->dailyAt('07:00');

Schedule::command('accounting:bank-feeds')->hourly()->withoutOverlapping();

Schedule::command('accounting:reverse-adjustments')->dailyAt('00:45')->withoutOverlapping();

Schedule::command('fleet:daily')->dailyAt('06:15');
Schedule::command('facilities:close-fixed')->dailyAt('06:30');

Schedule::command('workflow:overdue')->hourly()->withoutOverlapping();
