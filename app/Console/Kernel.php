<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected function schedule(Schedule $schedule): void
    {
        // Run queue worker every minute
        $schedule->command('queue:work --once --queue=premium,default')
            ->everyMinute()
            ->withoutOverlapping();

        // Clean up old completed videos (optional)
        $schedule->command('videos:cleanup')
            ->daily()
            ->at('02:00');
    }

    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
