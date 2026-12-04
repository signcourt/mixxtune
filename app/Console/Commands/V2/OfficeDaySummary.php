<?php

namespace App\Console\Commands\V2;

use App\Services\V2\Office\WorkClock;
use App\Services\V2\StaffAlerts;
use Illuminate\Console\Command;

/*
 * W251 MIXXTUNE_WORK_CLOCK: every evening the Super Admins get the day of each staff member -
 * worked / inactive / break / no signal, and who is short of the full day. Bell + e-mail.
 */
class OfficeDaySummary extends Command
{
    protected $signature = 'office:day-summary {--date=} {--pretend}';

    protected $description = 'Office: the day\'s work time of every staff member, to the Super Admins';

    public function handle(WorkClock $clock, StaffAlerts $alerts): int
    {
        if (!WorkClock::ready()) {
            $this->info('Work clock table is not here yet.');

            return self::SUCCESS;
        }
        $date = $this->option('date') ?: $clock->today();
        [$lines, $short, $count] = $clock->summary($date);
        foreach ($lines as $l) {
            $this->line($l);
        }
        if ($count === 0 || $this->option('pretend')) {
            $this->info('Nothing sent ('.($count === 0 ? 'no staff' : 'pretend').').');

            return self::SUCCESS;
        }
        $title = 'Office work time '.\Illuminate\Support\Carbon::parse($date)->format('d M').': '.($short === 0 ? 'everybody complete' : $short.' of '.$count.' short');
        $supers = $alerts->superAdmins();
        try {
            $alerts->bell($supers, 'office.day_summary', $title, implode("\n", $lines), '/office/admin/worktime?date='.$date, $short === 0 ? 'info' : 'warning');
            $alerts->email($supers, $title, $lines, rtrim((string) config('app.url'), '/').'/office/admin/worktime?date='.$date);
        } catch (\Throwable $e) {
            report($e);
        }
        $this->info('Sent to '.$supers->count().' Super Admin(s).');

        return self::SUCCESS;
    }
}
