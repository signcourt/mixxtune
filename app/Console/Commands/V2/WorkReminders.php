<?php

namespace App\Console\Commands\V2;

use App\Services\V2\Work\WorkService;
use Illuminate\Console\Command;

/*
 * W247 MIXXTUNE_WORK_STATION: Work Station reminders, run every hour.
 * - a dated step: the desk is told one day before and on the day (once a day);
 * - late: the channel's Manager is told; still late 2 days after that: the Super Admins.
 */
class WorkReminders extends Command
{
    protected $signature = 'work:reminders';

    protected $description = 'Work Station: remind desks about dated steps and tell managers about late ones';

    public function handle(WorkService $work): int
    {
        if (!WorkService::ready()) {
            $this->info('Work Station tables are not here yet.');

            return self::SUCCESS;
        }
        $n = $work->remind();
        $this->info('Work reminders - due today: '.$n['today'].', due tomorrow: '.$n['tomorrow'].', late to manager: '.$n['manager'].', late to super admin: '.$n['super']);

        return self::SUCCESS;
    }
}
