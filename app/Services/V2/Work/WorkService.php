<?php

namespace App\Services\V2\Work;

use App\Models\User;
use App\Services\V2\StaffAlerts;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/*
 * W247 MIXXTUNE_WORK_STATION
 * Channels, the staff of each channel by desk, and the work on one piece of content (any YouTube video,
 * not only a song) as a chain of steps.
 * A step is given to a desk of a channel (not to one person): whoever sits on that desk for that
 * channel sees it and presses "Done" or "Pending + reason". No file is ever kept here.
 */
class WorkService
{
    public const TZ = 'Asia/Kolkata';

    public const DESKS = [
        'audio' => 'Audio',
        'video' => 'Video Editor',
        'poster' => 'Poster',
        'uploader' => 'Uploader',
        'operations' => 'Operations',
    ];

    /* step => [desk, title] */
    public const STEPS = [
        1 => ['audio', 'Audio ready'],
        2 => ['video', 'Video ready'],
        3 => ['poster', 'Poster ready'],
        4 => ['uploader', 'Upload to the channel + details'],
        5 => ['operations', 'Copyright claim placed'],
        6 => ['operations', 'Release the claim'],
        7 => ['operations', 'Check what is still claimed'],
    ];

    public const YT_HOSTS = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'studio.youtube.com', 'youtu.be'];

    public function __construct(private readonly StaffAlerts $alerts)
    {
    }

    public static function ready(): bool
    {
        try {
            return \Illuminate\Support\Facades\Schema::hasTable('office_job_steps');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function today(): string
    {
        return Carbon::now(self::TZ)->toDateString();
    }

    public function role(User $user): string
    {
        return strtolower(str_replace('-', '_', (string) $user->role));
    }

    public function isBoss(User $user): bool
    {
        return in_array($this->role($user), ['admin', 'super_admin'], true);
    }

    public function isOffice(User $user): bool
    {
        return in_array($this->role($user), ['staff', 'admin', 'super_admin'], true);
    }

    public static function youtubeUrl(?string $url): bool
    {
        $url = trim((string) $url);
        if ($url === '' || strlen($url) > 500 || !str_starts_with(strtolower($url), 'https://')) {
            return false;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return in_array($host, self::YT_HOSTS, true);
    }

    /** [channel_id => [desk, desk]] for this person */
    public function seats(User $user): array
    {
        $out = [];
        foreach (DB::table('office_channel_staff')->where('user_id', $user->id)->get(['channel_id', 'desk']) as $r) {
            $out[(int) $r->channel_id][] = (string) $r->desk;
        }

        return $out;
    }

    public function canAct(User $user, object $step): bool
    {
        if ($this->isBoss($user)) {
            return true;
        }

        return DB::table('office_channel_staff')->where('user_id', $user->id)
            ->where('channel_id', $step->channel_id)->where('desk', $step->desk)->exists();
    }

    /** steps this person can work on (query, not yet limited to "today") */
    public function mine(User $user)
    {
        $q = DB::table('office_job_steps as s')
            ->join('office_jobs as j', 'j.id', '=', 's.job_id')
            ->join('office_channels as c', 'c.id', '=', 's.channel_id')
            ->where('j.status', 'open')
            ->select('s.*', 'j.song_name', 'j.release_date', 'j.youtube_url', 'j.claim_release_on', 'c.name as channel_name', 'c.url as channel_url');
        if (!$this->isBoss($user)) {
            $seats = $this->seats($user);
            if (!$seats) {
                return $q->whereRaw('1 = 0');
            }
            $q->where(function ($w) use ($seats) {
                foreach ($seats as $channelId => $desks) {
                    $w->orWhere(fn ($x) => $x->where('s.channel_id', $channelId)->whereIn('s.desk', array_values(array_unique($desks))));
                }
            });
        }

        return $q;
    }

    /* ---------------- jobs ---------------- */

    public function createJob(User $by, int $channelId, string $song, ?string $releaseDate, int $claimDays = 30, array $skip = []): int
    {
        $channel = DB::table('office_channels')->where('id', $channelId)->where('is_active', true)->first();
        if (!$channel) {
            throw ValidationException::withMessages(['channel_id' => 'Choose an active channel.']);
        }
        $claimDays = max(1, min(365, $claimDays));
        $now = now();

        $skip = array_values(array_intersect([1, 2, 3], array_map('intval', $skip))); /* desks this content does not need */
        $tell = [];
        $jobId = DB::transaction(function () use ($by, $channel, $song, $releaseDate, $claimDays, $now, $skip, &$tell) {
            $jobId = (int) DB::table('office_jobs')->insertGetId([
                'channel_id' => $channel->id, 'song_name' => mb_substr(trim($song), 0, 200),
                'release_date' => $releaseDate ?: null, 'claim_days' => $claimDays, 'status' => 'open',
                'created_by' => $by->id, 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach (self::STEPS as $n => [$desk]) {
                $open = $n <= 3;
                DB::table('office_job_steps')->insert([
                    'job_id' => $jobId, 'channel_id' => $channel->id, 'step' => $n, 'round' => 1, 'desk' => $desk,
                    'status' => in_array($n, $skip, true) ? 'cancelled' : ($open ? 'open' : 'waiting'),
                    'due_on' => $n <= 4 ? ($releaseDate ?: null) : null,
                    'opened_at' => $open ? $now : null,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            $this->log($jobId, null, 'created', $skip ? 'Not needed: step '.implode(', ', $skip) : null, $by);
            $tell = $this->advance($jobId);

            return $jobId;
        });

        foreach ([1 => 'audio', 2 => 'video', 3 => 'poster'] as $n => $desk) {
            if (in_array($n, $skip, true)) {
                continue;
            }
            $this->tellDesk((int) $channel->id, $desk, 'New work: '.$song, $channel->name.' — '.self::DESKS[$desk].' desk. Open the Work Station.');
        }

        $this->send($tell);

        return $jobId;
    }

    public function cancelJob(User $by, int $jobId, ?string $why = null): void
    {
        DB::transaction(function () use ($by, $jobId, $why) {
            $job = DB::table('office_jobs')->where('id', $jobId)->lockForUpdate()->first();
            if (!$job || $job->status !== 'open') {
                throw ValidationException::withMessages(['job' => 'This work is already closed.']);
            }
            DB::table('office_jobs')->where('id', $jobId)->update(['status' => 'cancelled', 'finished_at' => now(), 'updated_at' => now()]);
            DB::table('office_job_steps')->where('job_id', $jobId)->whereIn('status', ['waiting', 'open', 'pending'])->update(['status' => 'cancelled', 'updated_at' => now()]);
            $this->log($jobId, null, 'cancelled', $why, $by);
        });
    }

    /** the day the claim is to be released, changed by a Manager / Super Admin */
    public function setClaimDate(User $by, int $jobId, string $date): void
    {
        DB::transaction(function () use ($by, $jobId, $date) {
            $job = DB::table('office_jobs')->where('id', $jobId)->lockForUpdate()->first();
            if (!$job || $job->status !== 'open') {
                throw ValidationException::withMessages(['job' => 'This work is already closed.']);
            }
            $d = Carbon::parse($date, self::TZ)->toDateString();
            DB::table('office_jobs')->where('id', $jobId)->update(['claim_release_on' => $d, 'updated_at' => now()]);
            DB::table('office_job_steps')->where('job_id', $jobId)->where('step', 6)->where('status', 'open')
                ->update(['due_on' => $d, 'show_from' => Carbon::parse($d)->subDay()->toDateString(), 'reminded_on' => null, 'late_level' => 0, 'updated_at' => now()]);
            $this->log($jobId, null, 'claim_date', 'Claim release day set to '.$d, $by);
        });
    }

    /* ---------------- step actions ---------------- */

    private function lockedStep(User $user, int $stepId): object
    {
        $step = DB::table('office_job_steps')->where('id', $stepId)->lockForUpdate()->first();
        abort_unless($step, 404);
        abort_unless($this->canAct($user, $step), 403, 'This step is not on your desk.');
        $job = DB::table('office_jobs')->where('id', $step->job_id)->first();
        if (!$job || $job->status !== 'open' || !in_array($step->status, ['open', 'pending'], true)) {
            throw ValidationException::withMessages(['step' => 'This step is not open any more.']);
        }
        if ($step->show_from && $step->show_from > $this->today()) {
            throw ValidationException::withMessages(['step' => 'This step opens on '.Carbon::parse($step->show_from)->format('d M Y').'.']);
        }

        return $step;
    }

    public function done(User $user, int $stepId, ?string $note = null, ?string $link = null): void
    {
        $tell = DB::transaction(function () use ($user, $stepId, $note, $link) {
            $step = $this->lockedStep($user, $stepId);
            $link = trim((string) $link) ?: null;
            if ((int) $step->step === 4 && !self::youtubeUrl($link)) {
                throw ValidationException::withMessages(['link' => 'Paste the YouTube link of the uploaded video (https://youtube.com/… or https://youtu.be/…).']);
            }
            if ($link !== null && !self::youtubeUrl($link)) {
                throw ValidationException::withMessages(['link' => 'Only a YouTube link (https) can be saved here.']);
            }
            DB::table('office_job_steps')->where('id', $step->id)->update([
                'status' => 'done', 'done_at' => now(), 'acted_by' => $user->id,
                'note' => $note ? mb_substr($note, 0, 1000) : null, 'link' => $link, 'updated_at' => now(),
            ]);
            $this->log((int) $step->job_id, (int) $step->id, 'done', $note, $user);

            return $this->advance((int) $step->job_id);
        });
        $this->send($tell);
    }

    public function pending(User $user, int $stepId, string $reason): void
    {
        $step = DB::transaction(function () use ($user, $stepId, $reason) {
            $step = $this->lockedStep($user, $stepId);
            DB::table('office_job_steps')->where('id', $step->id)->update([
                'status' => 'pending', 'pending_reason' => mb_substr($reason, 0, 1000), 'acted_by' => $user->id, 'updated_at' => now(),
            ]);
            $this->log((int) $step->job_id, (int) $step->id, 'pending', $reason, $user);

            return $step;
        });
        try {
            $job = DB::table('office_jobs')->where('id', $step->job_id)->first();
            $this->alerts->bell($this->managers((int) $step->channel_id), 'work.step_pending',
                'Pending: '.self::STEPS[(int) $step->step][1].' — '.($job->song_name ?? ''),
                $user->name.': '.mb_substr($reason, 0, 300), '/work/board', 'warning', ['step_id' => (int) $step->id]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** step 7: something is still claimed -> a new "release the claim" step, and a new check after it */
    public function stillClaimed(User $user, int $stepId, string $note, ?string $releaseOn = null): void
    {
        $tell = DB::transaction(function () use ($user, $stepId, $note, $releaseOn) {
            $step = $this->lockedStep($user, $stepId);
            if ((int) $step->step !== 7) {
                throw ValidationException::withMessages(['step' => 'Only the claim check can say "still claimed".']);
            }
            $today = $this->today();
            $on = $releaseOn ? Carbon::parse($releaseOn, self::TZ)->toDateString() : $today;
            if ($on < $today) {
                $on = $today;
            }
            $now = now();
            DB::table('office_job_steps')->where('id', $step->id)->update([
                'status' => 'done', 'done_at' => $now, 'acted_by' => $user->id,
                'note' => 'Still claimed: '.mb_substr($note, 0, 900), 'updated_at' => $now,
            ]);
            $round = (int) $step->round + 1;
            foreach ([6, 7] as $n) {
                DB::table('office_job_steps')->insert([
                    'job_id' => $step->job_id, 'channel_id' => $step->channel_id, 'step' => $n, 'round' => $round, 'desk' => 'operations',
                    'status' => $n === 6 ? 'open' : 'waiting',
                    'show_from' => $n === 6 ? $on : null, 'due_on' => $n === 6 ? $on : null,
                    'opened_at' => $n === 6 ? $now : null, 'note' => $n === 6 ? mb_substr($note, 0, 1000) : null,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            $this->log((int) $step->job_id, (int) $step->id, 'still_claimed', $note, $user);
            $job = DB::table('office_jobs')->where('id', $step->job_id)->first();

            return [[(int) $step->channel_id, 'operations', 'Claim still there: '.($job->song_name ?? ''), 'Release the claim again (round '.$round.').']];
        });
        $this->send($tell);
    }

    /** opens whatever became possible; returns the desks to tell: [[channel, desk, title, message], ...] */
    private function advance(int $jobId): array
    {
        $job = DB::table('office_jobs')->where('id', $jobId)->lockForUpdate()->first();
        $steps = DB::table('office_job_steps')->where('job_id', $jobId)->orderBy('round')->orderBy('step')->get();
        $by = fn (int $n, ?int $round = null) => $steps->filter(fn ($s) => (int) $s->step === $n && ($round === null || (int) $s->round === $round))->last();
        $tell = [];
        $now = now();
        $today = $this->today();
        $channel = (int) $job->channel_id;

        $s2 = $by(2); $s3 = $by(3); $s4 = $by(4); $s5 = $by(5);
        if ($s4 && $s4->status === 'waiting' && in_array($s2?->status, ['done', 'cancelled'], true) && in_array($s3?->status, ['done', 'cancelled'], true)) {
            DB::table('office_job_steps')->where('id', $s4->id)->update(['status' => 'open', 'opened_at' => $now, 'updated_at' => $now]);
            $tell[] = [$channel, 'uploader', 'Ready to upload: '.$job->song_name, 'Everything before the upload is done. Upload it to the channel and fill the details.'];
        }
        if ($s4 && $s4->status === 'done' && $s5 && $s5->status === 'waiting') {
            $claimOn = Carbon::parse($today)->addDays((int) $job->claim_days)->toDateString();
            DB::table('office_jobs')->where('id', $jobId)->update(['youtube_url' => $s4->link, 'claim_release_on' => $claimOn, 'updated_at' => $now]);
            DB::table('office_job_steps')->where('id', $s5->id)->update([
                'status' => 'open', 'opened_at' => $now, 'due_on' => Carbon::parse($today)->addDays(2)->toDateString(), 'updated_at' => $now,
            ]);
            $s6 = $by(6, 1);
            if ($s6 && $s6->status === 'waiting') {
                DB::table('office_job_steps')->where('id', $s6->id)->update([
                    'status' => 'open', 'opened_at' => $now, 'due_on' => $claimOn,
                    'show_from' => Carbon::parse($claimOn)->subDay()->toDateString(), 'updated_at' => $now,
                ]);
            }
            $tell[] = [$channel, 'operations', 'Uploaded: '.$job->song_name, 'Place the copyright claim. The claim release is set for '.Carbon::parse($claimOn)->format('d M Y').'.'];
        }
        /* a finished "release the claim" opens its check three days later */
        foreach ($steps->where('step', 6)->where('status', 'done') as $six) {
            $seven = $by(7, (int) $six->round);
            if ($seven && $seven->status === 'waiting') {
                $on = Carbon::parse($today)->addDays(3)->toDateString();
                DB::table('office_job_steps')->where('id', $seven->id)->update(['status' => 'open', 'opened_at' => $now, 'show_from' => $on, 'due_on' => $on, 'updated_at' => $now]);
            }
        }

        $left = DB::table('office_job_steps')->where('job_id', $jobId)->whereIn('status', ['waiting', 'open', 'pending'])->count();
        if ($left === 0) {
            DB::table('office_jobs')->where('id', $jobId)->update(['status' => 'done', 'finished_at' => $now, 'updated_at' => $now]);
            $this->log($jobId, null, 'finished', null, null);
        }

        return $tell;
    }

    /* ---------------- telling people ---------------- */

    private function send(array $tell): void
    {
        foreach ($tell as [$channel, $desk, $title, $message]) {
            $this->tellDesk($channel, $desk, $title, $message);
        }
    }

    public function deskUsers(int $channelId, string $desk): Collection
    {
        $ids = DB::table('office_channel_staff')->where('channel_id', $channelId)->where('desk', $desk)->pluck('user_id');

        return $ids->isEmpty() ? collect() : User::query()->whereIn('id', $ids)->where('account_status', 'active')->get();
    }

    /** the Managers of a channel; when none is set, the Super Admins */
    public function managers(int $channelId): Collection
    {
        $m = $this->deskUsers($channelId, 'manager');

        return $m->isEmpty() ? $this->alerts->superAdmins() : $m;
    }

    public function tellDesk(int $channelId, string $desk, string $title, string $message, string $severity = 'info'): void
    {
        try {
            $users = $this->deskUsers($channelId, $desk);
            if ($users->isEmpty()) {
                $name = (string) DB::table('office_channels')->where('id', $channelId)->value('name');
                $this->alerts->bell($this->managers($channelId), 'work.no_staff', 'Nobody on the '.(self::DESKS[$desk] ?? $desk).' desk — '.$name,
                    $title.'. Put a staff member on this desk (Work Station → Channels).', '/work/channels', 'warning');

                return;
            }
            $this->alerts->bell($users, 'work.step_open', $title, $message, '/work', $severity);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function log(int $jobId, ?int $stepId, string $action, ?string $note, ?User $by): void
    {
        DB::table('office_job_logs')->insert([
            'job_id' => $jobId, 'step_id' => $stepId, 'action' => $action,
            'note' => $note ? mb_substr($note, 0, 1000) : null, 'user_id' => $by?->id, 'created_at' => now(),
        ]);
    }

    /* ---------------- reminders (work:reminders) ---------------- */

    public function remind(): array
    {
        $today = $this->today();
        $tomorrow = Carbon::parse($today)->addDay()->toDateString();
        $n = ['today' => 0, 'tomorrow' => 0, 'manager' => 0, 'super' => 0];

        $rows = DB::table('office_job_steps as s')->join('office_jobs as j', 'j.id', '=', 's.job_id')
            ->join('office_channels as c', 'c.id', '=', 's.channel_id')
            ->where('j.status', 'open')->whereIn('s.status', ['open', 'pending'])->whereNotNull('s.due_on')
            ->get(['s.*', 'j.song_name', 'c.name as channel_name']);

        foreach ($rows as $s) {
            $title = self::STEPS[(int) $s->step][1].' — '.$s->song_name;
            $where = $s->channel_name.' · '.(self::DESKS[$s->desk] ?? $s->desk);
            if (in_array($s->due_on, [$today, $tomorrow], true) && $s->reminded_on !== $today) {
                $when = $s->due_on === $today ? 'today' : 'tomorrow';
                $this->tellDesk((int) $s->channel_id, (string) $s->desk, ($when === 'today' ? 'Due today: ' : 'Due tomorrow: ').$title, $where, 'warning');
                DB::table('office_job_steps')->where('id', $s->id)->update(['reminded_on' => $today]);
                $n[$when]++;
            }
            if ($s->due_on < $today) {
                $days = (int) Carbon::parse($s->due_on)->diffInDays(Carbon::parse($today));
                $why = $s->status === 'pending' && $s->pending_reason ? ' Pending: '.mb_substr((string) $s->pending_reason, 0, 200) : '';
                try {
                    if ((int) $s->late_level < 1) {
                        $this->alerts->bell($this->managers((int) $s->channel_id), 'work.step_late', 'Late: '.$title, $where.' · was due '.Carbon::parse($s->due_on)->format('d M').'.'.$why, '/work/board', 'warning', ['step_id' => (int) $s->id]);
                        DB::table('office_job_steps')->where('id', $s->id)->update(['late_level' => 1]);
                        $n['manager']++;
                    } elseif ((int) $s->late_level < 2 && $days >= 3) {
                        $this->alerts->bell($this->alerts->superAdmins(), 'work.step_very_late', 'Still late ('.$days.' days): '.$title, $where.' · was due '.Carbon::parse($s->due_on)->format('d M').'.'.$why, '/work/board', 'danger', ['step_id' => (int) $s->id]);
                        DB::table('office_job_steps')->where('id', $s->id)->update(['late_level' => 2]);
                        $n['super']++;
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        return $n;
    }
}
