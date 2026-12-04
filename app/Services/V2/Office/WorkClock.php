<?php

namespace App\Services\V2\Office;

use App\Models\Office\Attendance;
use App\Models\User;
use App\Services\V2\SystemSettingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * W251 MIXXTUNE_WORK_CLOCK
 * From login to logout the open Work Station page says every half minute whether the keyboard / mouse
 * is in use. Those "beats" are joined into stretches: active, idle (no activity and no answer to the
 * "are you working?" pop-up) and break. A stretch with no beat at all is "no signal" (page closed,
 * computer off, logged out). Nothing typed or shown on the screen is ever read - only in use / not in use.
 */
class WorkClock
{
    public const TZ = 'Asia/Kolkata';

    /* a beat comes every 30 s; after this many seconds without one the stretch is over */
    public const GAP = 150;

    public const ASK_AFTER = 60;       /* W255: seconds without activity before the pop-up asks (1 + 1 = inactive after 2 minutes) */

    public const ANSWER_WITHIN = 60;   /* seconds to answer before the time counts as inactive */

    public static function ready(): bool
    {
        try {
            return \Illuminate\Support\Facades\Schema::hasTable('office_activity_segments');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function today(): string
    {
        return Carbon::now(self::TZ)->toDateString();
    }

    public const DAYS = ['mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday'];

    /* W254: the office week - for each day: working or off, and from / to. Default Mon-Sat 10:00-19:00, Sunday off. */
    public static function week(): array
    {
        $week = [];
        foreach (array_keys(self::DAYS) as $d) {
            $week[$d] = ['on' => $d !== 'sun', 'from' => '10:00', 'to' => '19:00'];
        }
        try {
            $saved = json_decode((string) app(SystemSettingService::class)->get('office.week', ''), true);
        } catch (\Throwable $e) {
            $saved = null;
        }
        if (is_array($saved)) {
            foreach ($week as $d => $row) {
                $s = $saved[$d] ?? null;
                if (is_array($s) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) ($s['from'] ?? '')) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) ($s['to'] ?? '')) && $s['to'] > $s['from']) {
                    $week[$d] = ['on' => (bool) ($s['on'] ?? false), 'from' => $s['from'], 'to' => $s['to']];
                }
            }
        }

        return $week;
    }

    /** the office hours of one date: null on a weekly off, else [start, end] as moments */
    public static function shift(?string $date = null): ?array
    {
        $date = $date ?: Carbon::now(self::TZ)->toDateString();
        $key = strtolower(Carbon::parse($date, self::TZ)->format('D'));
        $row = self::week()[$key] ?? null;
        if (!$row || !$row['on']) {
            return null;
        }

        return [Carbon::parse($date.' '.$row['from'].':00', self::TZ), Carbon::parse($date.' '.$row['to'].':00', self::TZ)];
    }

    /** work a full day asks for: the office hours of that date minus the lunch break inside them; 0 on a weekly off */
    public static function targetSeconds(?string $date = null): int
    {
        $shift = self::shift($date);
        if (!$shift) {
            return 0;
        }
        $secs = (int) $shift[0]->diffInSeconds($shift[1], true);
        $lunch = self::lunch($date);
        if ($lunch && $lunch[0]->lt($shift[1]) && $lunch[1]->gt($shift[0])) {
            $a = $lunch[0]->gt($shift[0]) ? $lunch[0] : $shift[0];
            $b = $lunch[1]->lt($shift[1]) ? $lunch[1] : $shift[1];
            $secs -= (int) $a->diffInSeconds($b, true);
        }

        return max(0, $secs);
    }

    /* W253: the lunch break the Super Admin set - [start, end] of that day as moments, or null when none is set */
    public static function lunch(?string $date = null): ?array
    {
        try {
            $s = app(SystemSettingService::class);
            $at = trim((string) $s->get('office.lunch_start', ''));
            $mins = (int) $s->get('office.lunch_minutes', 0);
        } catch (\Throwable $e) {
            return null;
        }
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $at) || $mins < 5) {
            return null;
        }
        $start = Carbon::parse(($date ?: Carbon::now(self::TZ)->toDateString()).' '.$at.':00', self::TZ);

        return [$start, $start->copy()->addMinutes(min(180, $mins)), $at, min(180, $mins)];
    }

    private function lunchInfo(): array
    {
        $l = self::lunch();
        if (!$l) {
            return ['lunch' => null];
        }

        return ['lunch' => ['start' => $l[0]->timestamp, 'end' => $l[1]->timestamp, 'from' => $l[0]->format('h:i A'), 'to' => $l[1]->format('h:i A')]];
    }

    /** one beat from the open page */
    public function beat(User $user, string $state, int $back = 0, string $mode = 'page'): array
    {
        $date = $this->today();
        $att = Attendance::query()->where('user_id', $user->id)->whereDate('work_date', $date)->first();
        if (!$att || !$att->clock_in_at) {
            /* a login that did not pass the usual door (invitation link, a session kept overnight): the day starts now */
            $att = app(OfficeService::class)->clockIn($user);
        }
        if ($att->clock_out_at) {
            return ['tracking' => false] + $this->config();
        }
        /* W255: staff no longer have a break button - somebody still "on break" from before is simply back */
        if ($att->on_break) {
            $att = app(OfficeService::class)->endBreak($user);
        }
        $lunch = self::lunch($date);
        if ($lunch && now()->betweenIncluded($lunch[0], $lunch[1])) {
            /* W253: lunch time is break time for everybody, confirmed or not */
            $state = 'break';
        } elseif (!in_array($state, ['active', 'idle'], true)) {
            $state = 'active';
        }
        $mode = $mode === 'system' ? 'system' : 'page';
        $now = now();

        DB::transaction(function () use ($user, $date, $state, $back, $mode, $now) {
            $open = DB::table('office_activity_segments')->where('user_id', $user->id)->where('work_date', $date)
                ->orderByDesc('id')->lockForUpdate()->first();
            $fresh = $open && $open->last_beat_at && Carbon::parse($open->last_beat_at)->diffInSeconds($now, true) <= self::GAP;

            if ($open && $fresh && $open->state === $state) {
                DB::table('office_activity_segments')->where('id', $open->id)->update(['ended_at' => $now, 'last_beat_at' => $now, 'mode' => $mode, 'updated_at' => $now]);

                return;
            }

            $start = $now->copy();
            if ($open && $fresh) {
                /* going idle: the idle time began when the activity stopped, not when the pop-up ran out */
                if ($state === 'idle' && $open->state === 'active' && $back > 0) {
                    $cut = $now->copy()->subSeconds(min($back, 900));
                    $openStart = Carbon::parse($open->started_at);
                    if ($cut->lt($openStart)) {
                        $cut = $openStart;
                    }
                    $start = $cut;
                }
                DB::table('office_activity_segments')->where('id', $open->id)->update(['ended_at' => $start, 'updated_at' => $now]);
            }
            DB::table('office_activity_segments')->insert([
                'user_id' => $user->id, 'work_date' => $date, 'state' => $state, 'mode' => $mode,
                'started_at' => $start, 'ended_at' => $now, 'last_beat_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
        });

        $day = $this->day((int) $user->id, $date, false);

        return ['tracking' => true, 'state' => $state, 'active' => $day['active'], 'idle' => $day['idle'], 'break' => $day['break'], 'target' => $day['target']] + $this->config();
    }

    public function config(): array
    {
        return ['ask_after' => self::ASK_AFTER, 'answer_within' => self::ANSWER_WITHIN, 'now' => now()->timestamp] + $this->lunchInfo();
    }

    /** the whole day of one staff member */
    public function day(int $userId, string $date, bool $withList = true): array
    {
        $rows = DB::table('office_activity_segments')->where('user_id', $userId)->where('work_date', $date)->orderBy('started_at')->orderBy('id')->get();
        $sum = ['active' => 0, 'idle' => 0, 'break' => 0];
        $lunch = self::lunch($date);
        $fmt = fn (Carbon $c) => $c->copy()->timezone(self::TZ)->format('h:i:s A');
        $list = [];
        $gap = 0;
        $prevEnd = null;
        $mode = null;
        foreach ($rows as $r) {
            $s = Carbon::parse($r->started_at);
            $e = Carbon::parse($r->ended_at ?: $r->started_at);
            $secs = max(0, (int) $s->diffInSeconds($e, true));
            if ($e->lt($s)) {
                $secs = 0;
            }
            $sum[$r->state] = ($sum[$r->state] ?? 0) + $secs;
            if ($prevEnd && $s->gt($prevEnd)) {
                $g = (int) $prevEnd->diffInSeconds($s, true);
                if ($g > 5) {
                    /* W253: the part of a hole that lies in the lunch break is break time, the rest is "no signal" */
                    $parts = [['off', $prevEnd->copy(), $s->copy()]];
                    if ($lunch && $prevEnd->lt($lunch[1]) && $s->gt($lunch[0])) {
                        $a = $prevEnd->gt($lunch[0]) ? $prevEnd->copy() : $lunch[0]->copy();
                        $b = $s->lt($lunch[1]) ? $s->copy() : $lunch[1]->copy();
                        /* W256: coming back late from the lunch break is inactive time */
                        $parts = [['off', $prevEnd->copy(), $a], ['break', $a, $b], ['idle', $b, $s->copy()]];
                    }
                    foreach ($parts as [$what, $from, $to]) {
                        $n = $to->gt($from) ? (int) $from->diffInSeconds($to, true) : 0;
                        if ($n <= 0) {
                            continue;
                        }
                        if ($what === 'off') {
                            $gap += $n;
                        } else {
                            $sum[$what] += $n;
                        }
                        if ($withList) {
                            $list[] = ['state' => $what, 'from' => $fmt($from), 'to' => $fmt($to), 'seconds' => $n, 'from_ts' => $from->timestamp, 'to_ts' => $to->timestamp, 'lunch' => $what === 'break', 'late' => $what === 'idle'];
                        }
                    }
                }
            }
            if ($withList && $secs > 0) {
                $list[] = ['state' => $r->state, 'from' => $s->copy()->timezone(self::TZ)->format('h:i:s A'), 'to' => $e->copy()->timezone(self::TZ)->format('h:i:s A'), 'seconds' => $secs, 'from_ts' => $s->timestamp, 'to_ts' => $e->timestamp];
            }
            $prevEnd = $prevEnd && $prevEnd->gt($e) ? $prevEnd : $e;
            $mode = $r->mode;
        }
        $last = $rows->last();
        $first = $rows->first();
        $live = 'off';
        $isToday = $date === $this->today();
        if ($isToday && $last && $last->last_beat_at && Carbon::parse($last->last_beat_at)->diffInSeconds(now(), true) <= self::GAP) {
            $live = $last->state; /* active | idle | break */
        }
        $target = self::targetSeconds($date);
        $shift = self::shift($date);
        $firstAt = $first ? Carbon::parse($first->started_at) : null;
        $late = ($shift && $firstAt && $firstAt->gt($shift[0])) ? (int) $shift[0]->diffInSeconds($firstAt, true) : 0;

        return [
            'active' => $sum['active'], 'idle' => $sum['idle'], 'break' => $sum['break'], 'off' => $gap,
            'first' => $first ? Carbon::parse($first->started_at)->timezone(self::TZ)->format('h:i A') : null,
            'last' => $last ? Carbon::parse($last->ended_at ?: $last->started_at)->timezone(self::TZ)->format('h:i A') : null,
            'first_ts' => $first ? Carbon::parse($first->started_at)->timestamp : null,
            'last_ts' => $last ? Carbon::parse($last->ended_at ?: $last->started_at)->timestamp : null,
            'live' => $live,
            'mode' => $mode,
            'target' => $target,
            'left' => max(0, $target - $sum['active']),
            'percent' => $target > 0 ? (int) min(100, floor(100 * $sum['active'] / $target)) : 0,
            /* green = the day's time is complete, yellow = more than half, red = less */
            'colour' => $sum['active'] >= $target ? 'green' : ($sum['active'] >= $target / 2 ? 'yellow' : 'red'),
            /* W254 */
            'holiday' => $shift === null,
            'shift' => $shift ? $shift[0]->format('h:i A').' – '.$shift[1]->format('h:i A') : null,
            'late' => $late >= 300 ? $late : 0,
            'segments' => $withList ? $list : [],
        ];
    }

    public static function hms(int $seconds): string
    {
        return sprintf('%dh %02dm %02ds', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    /** the evening summary for the Super Admins: [lines, short] */
    public function summary(string $date): array
    {
        $staff = User::query()->where('role', 'staff')->whereNull('office_removed_at')->where('account_status', 'active')->orderBy('name')->get(['id', 'name']);
        $lines = [];
        $short = 0;
        foreach ($staff as $u) {
            $d = $this->day((int) $u->id, $date, false);
            if (!$d['first']) {
                $lines[] = $u->name.': '.($d['holiday'] ? 'weekly off.' : 'no login today.');
                if (!$d['holiday']) {
                    $short++;
                }

                continue;
            }
            $done = $d['active'] >= $d['target'];
            if (!$done) {
                $short++;
            }
            $lines[] = $u->name.': worked '.self::hms($d['active']).' ('.$d['first'].' – '.$d['last'].')'.($d['late'] ? ', came '.self::hms($d['late']).' late' : '').', inactive '.self::hms($d['idle']).', break '.self::hms($d['break']).', no signal '.self::hms($d['off']).' — '.($d['holiday'] ? 'worked on a weekly off' : ($done ? 'time complete' : self::hms($d['left']).' short'));
        }

        return [$lines, $short, $staff->count()];
    }
}
