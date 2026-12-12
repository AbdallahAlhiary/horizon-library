<?php

use App\Domain\Maintenance\MaintenanceRunner;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('library:maintain', function (MaintenanceRunner $runner) {
    $result = $runner->run();
    if ($result === null) {
        $this->warn('Another maintenance run is in progress.');

        return 0;
    }
    $this->info(sprintf('Expired %d holds, sent %d due-soon and %d overdue notices.',
        $result['expired_holds'], $result['due_soon'], $result['overdue']));

    return 0;
})->purpose('Expire uncollected holds and send due and overdue reminders');

Schedule::command('library:maintain')->hourly()->withoutOverlapping();
