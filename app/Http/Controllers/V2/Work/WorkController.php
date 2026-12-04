<?php

namespace App\Http\Controllers\V2\Work;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\V2\Work\WorkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/*
 * W247 MIXXTUNE_WORK_STATION - the staff Work Station (work.mixxtune.com, also /work on the normal address).
 * Staff: their channels and the steps on their desk. Manager / Super Admin: the board, channels and desks.
 */
class WorkController extends Controller
{
    public function __construct(private readonly WorkService $work)
    {
    }

    private function office(Request $request): User
    {
        $user = $request->user();
        abort_unless($user && $this->work->isOffice($user), 403, 'The Work Station is for office accounts only.');

        return $user;
    }

    private function boss(Request $request): User
    {
        $user = $this->office($request);
        abort_unless($this->work->isBoss($user), 403, 'Only a Manager or Super Admin can open this.');

        return $user;
    }

    private function d(?string $date, string $format = 'd M Y'): ?string
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }

    private function card(object $s, string $today): array
    {
        return [
            'id' => (int) $s->id,
            'step' => (int) $s->step,
            'round' => (int) $s->round,
            'title' => WorkService::STEPS[(int) $s->step][1],
            'desk' => WorkService::DESKS[$s->desk] ?? $s->desk,
            'status' => $s->status,
            'song' => $s->song_name,
            'channel' => $s->channel_name,
            'channel_url' => $s->channel_url,
            'release_date' => $this->d($s->release_date),
            'due' => $this->d($s->due_on),
            'due_iso' => $s->due_on,
            'late' => $s->due_on && $s->due_on < $today,
            'opens' => $this->d($s->show_from),
            'reason' => $s->status === 'pending' ? $s->pending_reason : null,
            'note' => (int) $s->step === 6 && (int) $s->round > 1 ? $s->note : null,
            'video_url' => $s->youtube_url,
            'need_link' => (int) $s->step === 4,
            'fresh_at' => max($s->opened_at ? Carbon::parse($s->opened_at)->timestamp : 0, $s->show_from ? Carbon::parse($s->show_from, WorkService::TZ)->timestamp : 0),
        ];
    }

    /** the staff screen */
    public function index(Request $request): Response
    {
        $user = $this->office($request);
        $today = $this->work->today();
        $boss = $this->work->isBoss($user);

        $rows = $this->work->mine($user)->whereIn('s.status', ['open', 'pending'])->orderByRaw('s.due_on is null')->orderBy('s.due_on')->orderBy('s.id')->limit(400)->get();
        $now = $rows->filter(fn ($s) => !$s->show_from || $s->show_from <= $today)->map(fn ($s) => $this->card($s, $today))->values();
        $later = $rows->filter(fn ($s) => $s->show_from && $s->show_from > $today)->map(fn ($s) => $this->card($s, $today))->values();

        $seats = $this->work->seats($user);
        $channels = DB::table('office_channels')->where('is_active', true)
            ->when(!$boss, fn ($q) => $q->whereIn('id', array_keys($seats) ?: [0]))->orderBy('name')->get()
            ->map(fn ($c) => [
                'id' => (int) $c->id, 'name' => $c->name, 'url' => $c->url, 'category' => $c->category,
                'desks' => array_values(array_map(fn ($d) => WorkService::DESKS[$d] ?? ucfirst($d), array_unique($seats[(int) $c->id] ?? []))),
            ])->values();

        $recent = DB::table('office_job_steps as s')->join('office_jobs as j', 'j.id', '=', 's.job_id')->join('office_channels as c', 'c.id', '=', 's.channel_id')
            ->where('s.acted_by', $user->id)->where('s.status', 'done')->orderByDesc('s.done_at')->limit(10)
            ->get(['s.step', 's.done_at', 'j.song_name', 'c.name as channel_name'])
            ->map(fn ($r) => ['title' => WorkService::STEPS[(int) $r->step][1], 'song' => $r->song_name, 'channel' => $r->channel_name, 'when' => Carbon::parse($r->done_at)->timezone(WorkService::TZ)->format('d M, h:i A')]);

        return Inertia::render('V2/Work/My', [
            'role' => $this->work->role($user),
            'boss' => $boss,
            'channels' => $channels,
            'now' => $now,
            'later' => $later,
            'recent' => $recent,
            'serverNow' => now()->timestamp,
        ]);
    }

    /** what newly landed on my desk - asked every minute by the open page for the pop-up */
    public function fresh(Request $request): JsonResponse
    {
        $user = $this->office($request);
        if ($this->work->isBoss($user)) {
            /* a Manager / Super Admin sees every step on the board - the pop-up is for the desks */
            return response()->json(['now' => now()->timestamp, 'count' => 0, 'items' => []]);
        }
        $today = $this->work->today();
        $rows = $this->work->mine($user)->whereIn('s.status', ['open', 'pending'])
            ->where(fn ($q) => $q->whereNull('s.show_from')->orWhere('s.show_from', '<=', $today))->limit(400)->get();

        return response()->json([
            'now' => now()->timestamp,
            'count' => $rows->count(),
            'items' => $rows->map(fn ($s) => $this->card($s, $today))->map(fn ($c) => ['id' => $c['id'], 'title' => $c['title'], 'song' => $c['song'], 'channel' => $c['channel'], 'fresh_at' => $c['fresh_at']])->values(),
        ]);
    }

    public function done(Request $request, int $step): RedirectResponse
    {
        $user = $this->office($request);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000'], 'link' => ['nullable', 'string', 'max:500']]);
        $this->work->done($user, $step, $data['note'] ?? null, $data['link'] ?? null);

        return back()->with('success', 'Marked done. The next desk has been told.');
    }

    public function pending(Request $request, int $step): RedirectResponse
    {
        $user = $this->office($request);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000']]);
        $this->work->pending($user, $step, $data['reason']);

        return back()->with('success', 'Marked pending. The manager has been told the reason.');
    }

    public function stillClaimed(Request $request, int $step): RedirectResponse
    {
        $user = $this->office($request);
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:900'], 'release_on' => ['nullable', 'date']]);
        $this->work->stillClaimed($user, $step, $data['note'], $data['release_on'] ?? null);

        return back()->with('success', 'Saved. A new "Release the claim" step has been made.');
    }

    /* ---------------- Manager / Super Admin ---------------- */

    public function board(Request $request): Response
    {
        $user = $this->boss($request);
        $today = $this->work->today();
        $channelId = (int) $request->query('channel', 0);
        $show = $request->query('show') === 'closed' ? 'closed' : 'open';

        $channels = DB::table('office_channels')->orderByDesc('is_active')->orderBy('name')->get();
        $staff = DB::table('office_channel_staff as cs')->join('users as u', 'u.id', '=', 'cs.user_id')->get(['cs.channel_id', 'cs.desk', 'u.name']);
        $who = [];
        foreach ($staff as $r) {
            $who[(int) $r->channel_id][$r->desk][] = $r->name;
        }

        $jobs = DB::table('office_jobs')->when($channelId, fn ($q) => $q->where('channel_id', $channelId))
            ->when($show === 'open', fn ($q) => $q->where('status', 'open'), fn ($q) => $q->where('status', '!=', 'open'))
            ->orderByRaw('release_date is null')->orderBy('release_date')->orderByDesc('id')->limit(300)->get();
        $steps = $jobs->isEmpty() ? collect() : DB::table('office_job_steps as s')->leftJoin('users as u', 'u.id', '=', 's.acted_by')
            ->whereIn('s.job_id', $jobs->pluck('id'))->orderBy('s.round')->orderBy('s.step')->get(['s.*', 'u.name as actor'])->groupBy('job_id');
        $names = $channels->pluck('name', 'id');

        $list = $jobs->map(function ($j) use ($steps, $who, $names, $today) {
            $mine = $steps->get($j->id, collect());
            $current = $mine->first(fn ($s) => in_array($s->status, ['open', 'pending'], true));

            return [
                'id' => (int) $j->id, 'song' => $j->song_name, 'channel_id' => (int) $j->channel_id, 'channel' => $names[$j->channel_id] ?? '—',
                'release_date' => $this->d($j->release_date), 'status' => $j->status,
                'video_url' => $j->youtube_url, 'claim_on' => $this->d($j->claim_release_on), 'claim_on_iso' => $j->claim_release_on,
                'at' => $current ? WorkService::STEPS[(int) $current->step][1] : ($j->status === 'open' ? 'Waiting' : ucfirst($j->status)),
                'steps' => $mine->map(fn ($s) => [
                    'id' => (int) $s->id, 'step' => (int) $s->step, 'round' => (int) $s->round,
                    'title' => WorkService::STEPS[(int) $s->step][1], 'desk' => WorkService::DESKS[$s->desk] ?? $s->desk,
                    'status' => $s->status, 'due' => $this->d($s->due_on, 'd M'), 'opens' => $s->show_from && $s->show_from > $today ? $this->d($s->show_from, 'd M') : null,
                    'late' => in_array($s->status, ['open', 'pending'], true) && $s->due_on && $s->due_on < $today,
                    'reason' => $s->status === 'pending' ? $s->pending_reason : null,
                    'with' => $s->status === 'done' ? ($s->actor ?: '—') : implode(', ', $who[(int) $s->channel_id][$s->desk] ?? []),
                    'done_at' => $s->done_at ? Carbon::parse($s->done_at)->timezone(WorkService::TZ)->format('d M, h:i A') : null,
                    'note' => $s->note, 'link' => $s->link,
                    'can_act' => in_array($s->status, ['open', 'pending'], true) && (!$s->show_from || $s->show_from <= $today),
                ])->values(),
            ];
        })->values();

        $pending = DB::table('office_job_steps as s')->join('office_jobs as j', 'j.id', '=', 's.job_id')->leftJoin('users as u', 'u.id', '=', 's.acted_by')
            ->where('j.status', 'open')->where('s.status', 'pending')->when($channelId, fn ($q) => $q->where('s.channel_id', $channelId))
            ->orderBy('s.updated_at')->get(['s.id', 's.step', 's.channel_id', 's.pending_reason', 's.updated_at', 's.due_on', 'j.song_name', 'u.name as actor'])
            ->map(fn ($s) => [
                'id' => (int) $s->id, 'title' => WorkService::STEPS[(int) $s->step][1], 'song' => $s->song_name, 'channel' => $names[$s->channel_id] ?? '—',
                'reason' => $s->pending_reason, 'by' => $s->actor, 'since' => Carbon::parse($s->updated_at)->timezone(WorkService::TZ)->format('d M, h:i A'), 'due' => $this->d($s->due_on, 'd M'),
            ]);

        $calendar = DB::table('office_job_steps as s')->join('office_jobs as j', 'j.id', '=', 's.job_id')
            ->where('j.status', 'open')->whereIn('s.status', ['open', 'pending'])->whereNotNull('s.due_on')
            ->when($channelId, fn ($q) => $q->where('s.channel_id', $channelId))
            ->orderBy('s.due_on')->limit(200)->get(['s.step', 's.desk', 's.channel_id', 's.due_on', 's.status', 'j.song_name'])
            ->map(fn ($s) => [
                'date' => $this->d($s->due_on, 'D, d M Y'), 'iso' => $s->due_on, 'late' => $s->due_on < $today, 'today' => $s->due_on === $today,
                'title' => WorkService::STEPS[(int) $s->step][1], 'song' => $s->song_name, 'channel' => $names[$s->channel_id] ?? '—',
                'desk' => WorkService::DESKS[$s->desk] ?? $s->desk, 'status' => $s->status,
            ]);

        return Inertia::render('V2/Work/Board', [
            'role' => $this->work->role($user),
            'channels' => $channels->map(fn ($c) => ['id' => (int) $c->id, 'name' => $c->name, 'url' => $c->url, 'category' => $c->category, 'active' => (bool) $c->is_active])->values(),
            'channelId' => $channelId,
            'show' => $show,
            'jobs' => $list,
            'pending' => $pending,
            'calendar' => $calendar,
            'counts' => [
                'open' => DB::table('office_jobs')->where('status', 'open')->count(),
                'pending' => DB::table('office_job_steps as s')->join('office_jobs as j', 'j.id', '=', 's.job_id')->where('j.status', 'open')->where('s.status', 'pending')->count(),
                'late' => DB::table('office_job_steps as s')->join('office_jobs as j', 'j.id', '=', 's.job_id')->where('j.status', 'open')->whereIn('s.status', ['open', 'pending'])->where('s.due_on', '<', $today)->count(),
                'today' => DB::table('office_job_steps as s')->join('office_jobs as j', 'j.id', '=', 's.job_id')->where('j.status', 'open')->whereIn('s.status', ['open', 'pending'])->where('s.due_on', $today)->count(),
            ],
            'today' => $today,
        ]);
    }

    public function storeJob(Request $request): RedirectResponse
    {
        $user = $this->boss($request);
        $data = $request->validate([
            'channel_id' => ['required', 'integer'],
            'song_name' => ['required', 'string', 'min:1', 'max:200'],
            'release_date' => ['nullable', 'date'],
            'claim_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'skip' => ['nullable', 'array', 'max:3'],
            'skip.*' => ['integer', 'in:1,2,3'],
        ]);
        $this->work->createJob($user, (int) $data['channel_id'], $data['song_name'], $data['release_date'] ?? null, (int) ($data['claim_days'] ?? 30), $data['skip'] ?? []);

        return back()->with('success', 'Work created. The desks have been told.');
    }

    public function cancelJob(Request $request, int $job): RedirectResponse
    {
        $user = $this->boss($request);
        $data = $request->validate(['why' => ['nullable', 'string', 'max:500']]);
        $this->work->cancelJob($user, $job, $data['why'] ?? null);

        return back()->with('success', 'The work is closed. Its history is kept.');
    }

    public function claimDate(Request $request, int $job): RedirectResponse
    {
        $user = $this->boss($request);
        $data = $request->validate(['date' => ['required', 'date']]);
        $this->work->setClaimDate($user, $job, $data['date']);

        return back()->with('success', 'Claim release day saved.');
    }

    public function channels(Request $request): Response
    {
        $user = $this->boss($request);
        $rows = DB::table('office_channel_staff as cs')->join('users as u', 'u.id', '=', 'cs.user_id')->orderBy('u.name')
            ->get(['cs.id', 'cs.channel_id', 'cs.desk', 'u.name', 'u.email', 'u.role', 'u.id as user_id'])->groupBy('channel_id');
        $open = DB::table('office_jobs')->where('status', 'open')->selectRaw('channel_id, count(*) as n')->groupBy('channel_id')->pluck('n', 'channel_id');

        return Inertia::render('V2/Work/Channels', [
            'role' => $this->work->role($user),
            'channels' => DB::table('office_channels')->orderByDesc('is_active')->orderBy('name')->get()->map(fn ($c) => [
                'id' => (int) $c->id, 'name' => $c->name, 'url' => $c->url, 'category' => $c->category, 'active' => (bool) $c->is_active, 'open_jobs' => (int) ($open[$c->id] ?? 0),
                'staff' => $rows->get($c->id, collect())->map(fn ($r) => ['id' => (int) $r->id, 'name' => $r->name, 'email' => $r->email, 'role' => $r->role, 'desk' => $r->desk])->values(),
            ])->values(),
            'desks' => WorkService::DESKS + ['manager' => 'Manager (gets the late alerts)'],
            'people' => User::query()->whereIn('role', ['staff', 'admin'])->where('account_status', 'active')->orderBy('name')->get(['id', 'name', 'email', 'role'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role])->values(),
        ]);
    }

    public function saveChannel(Request $request): RedirectResponse
    {
        $user = $this->boss($request);
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'url' => ['required', 'string', 'max:500'],
            'category' => ['nullable', 'string', 'max:80'],
            'active' => ['nullable', 'boolean'],
        ]);
        if (!WorkService::youtubeUrl($data['url'])) {
            throw ValidationException::withMessages(['url' => 'Paste the channel link from YouTube (it must start with https://www.youtube.com/ or https://youtube.com/).']);
        }
        $row = ['name' => trim($data['name']), 'url' => trim($data['url']), 'category' => trim((string) ($data['category'] ?? '')) ?: null, 'is_active' => (bool) ($data['active'] ?? true), 'updated_at' => now()];
        if (!empty($data['id'])) {
            abort_unless(DB::table('office_channels')->where('id', $data['id'])->exists(), 404);
            DB::table('office_channels')->where('id', $data['id'])->update($row);
        } else {
            DB::table('office_channels')->insert($row + ['created_by' => $user->id, 'created_at' => now()]);
        }

        return back()->with('success', 'Channel saved.');
    }

    public function addStaff(Request $request, int $channel): RedirectResponse
    {
        $this->boss($request);
        abort_unless(DB::table('office_channels')->where('id', $channel)->exists(), 404);
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'desk' => ['required', Rule::in(array_merge(array_keys(WorkService::DESKS), ['manager']))],
        ]);
        $person = User::query()->where('id', $data['user_id'])->where('account_status', 'active')->first();
        if (!$person || !in_array($person->role, ['staff', 'admin'], true)) {
            throw ValidationException::withMessages(['user_id' => 'Choose an office staff member or a Manager.']);
        }
        if ($data['desk'] === 'manager' && $person->role !== 'admin') {
            throw ValidationException::withMessages(['desk' => 'Only a Manager account can be the channel manager.']);
        }
        DB::table('office_channel_staff')->updateOrInsert(
            ['channel_id' => $channel, 'user_id' => $person->id, 'desk' => $data['desk']],
            ['updated_at' => now(), 'created_at' => now()]
        );

        return back()->with('success', $person->name.' is on this desk now.');
    }

    public function removeStaff(Request $request, int $channel, int $seat): RedirectResponse
    {
        $this->boss($request);
        DB::table('office_channel_staff')->where('id', $seat)->where('channel_id', $channel)->delete();

        return back()->with('success', 'Removed from this desk.');
    }
}
