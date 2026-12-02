<?php

namespace App\Console\Commands\V2;

use App\Services\V2\StaffAlerts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/*
 * W246 MIXXTUNE_DISK_ALARM
 * On 2 Dec 2026 the server disk reached 100% (local backup copies) and the whole site answered 500.
 * Every hour: how full is the disk? From 80% the Super Admins get a bell + e-mail once a day,
 * from 90% every 3 hours - long before the site is in danger.
 */
class CheckDisk extends Command
{
    protected $signature = 'disk:check {--warn-at=80 : percent used that starts the warning} {--danger-at=90 : percent used that is urgent} {--pretend : only print, tell nobody}';

    protected $description = 'Warn the Super Admins when the server disk is filling up';

    public static function usage(string $path = '/'): array
    {
        $total = (float) @disk_total_space($path);
        $free = (float) @disk_free_space($path);
        $used = $total > 0 ? (int) round(($total - $free) / $total * 100) : 0;

        return ['total_gb' => round($total / 1073741824, 1), 'free_gb' => round($free / 1073741824, 1), 'used_percent' => $used];
    }

    public function handle(StaffAlerts $alerts): int
    {
        $u = self::usage(base_path());
        $warn = max(1, (int) $this->option('warn-at'));
        $danger = max($warn, (int) $this->option('danger-at'));
        $this->line('disk '.$u['used_percent'].'% used, '.$u['free_gb'].' GB free of '.$u['total_gb'].' GB');
        if ($u['total_gb'] <= 0 || $u['used_percent'] < $warn) {
            return self::SUCCESS;
        }

        $urgent = $u['used_percent'] >= $danger;
        $title = ($urgent ? 'URGENT: server disk ' : 'Server disk ').$u['used_percent'].'% full';
        $lines = [
            'The server disk is '.$u['used_percent'].'% full: '.$u['free_gb'].' GB free of '.$u['total_gb'].' GB.',
            $urgent ? 'At 100% the website stops working (this happened on 2 Dec 2026). Please act today.' : 'Nothing is broken yet. This is the early warning, so there is time to make room.',
            'What to do: tell your developer. Usual causes: backup copies left on the server (/var/backups), logs, or uploads that have outgrown the disk.',
        ];
        if ($this->option('pretend')) {
            $this->line('WOULD REPORT: '.$title);

            return self::SUCCESS;
        }
        /* 80-89%: once a day; 90%+: every 3 hours */
        $key = 'w246:disk-alert:'.($urgent ? 'urgent:'.now()->format('Ymd').':'.intdiv((int) now()->format('G'), 3) : 'warn:'.now('Asia/Kolkata')->toDateString());
        if (! Cache::add($key, 1, now()->addDay())) {
            $this->line('already reported');

            return self::SUCCESS;
        }
        $admins = $alerts->superAdmins();
        $alerts->bell($admins, 'server.disk', $title, $lines[0].' '.$lines[1], null, $urgent ? 'danger' : 'warning');
        $to = $alerts->email($admins, $urgent ? 'URGENT - server disk almost full' : 'server disk is filling up', $lines);
        $this->line('reported to: '.(implode(', ', $to) ?: 'bell only'));

        return self::SUCCESS;
    }
}
