<?php

namespace App\Http\Controllers\V2\Office;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\V2\FinanceAudit;
use App\Services\V2\Office\WorkClock;
use App\Services\V2\PermissionService;
use App\Services\V2\SystemSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/*
 * W251 MIXXTUNE_WORK_CLOCK: the staff work clock (beats from the open page) and the Super Admin's day view.
 */
class WorkClockController extends Controller
{
    public function __construct(private readonly WorkClock $clock)
    {
    }

    /** every 30 s from a staff member's open page */
    public function beat(Request $request): JsonResponse
    {
        $user = $request->user();
        /* a Super Admin looking through "Login as" is not the staff member working */
        if (!$user || $user->role !== 'staff' || !WorkClock::ready() || $request->session()->has('impersonator_user_id')) {
            return response()->json(['tracking' => false]);
        }
        $data = $request->validate([
            'state' => ['required', 'in:active,idle'],
            'back' => ['nullable', 'integer', 'min:0', 'max:3600'],
            'mode' => ['nullable', 'in:system,page'],
        ]);

        return response()->json($this->clock->beat($user, $data['state'], (int) ($data['back'] ?? 0), $data['mode'] ?? 'page'));
    }

    public function index(Request $request, PermissionService $permissions): Response
    {
        abort_unless($permissions->role($request->user()) === 'super_admin', 403, 'Only a Super Admin can open the work clock.');
        $today = $this->clock->today();
        $date = (string) $request->query('date', $today);
        try {
            $date = Carbon::parse($date)->toDateString();
        } catch (\Throwable $e) {
            $date = $today;
        }
        if ($date > $today) {
            $date = $today;
        }

        $staff = User::query()->where('role', 'staff')->whereNull('office_removed_at')->orderBy('name')->get(['id', 'name', 'email', 'account_status']);
        $rows = $staff->map(function ($u) use ($date) {
            $d = $this->clock->day((int) $u->id, $date, true);

            return ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'account_active' => $u->account_status === 'active'] + $d;
        })->values();

        return Inertia::render('V2/Office/WorkTime', [
            'role' => 'super_admin',
            'date' => $date,
            'today' => $today,
            'isToday' => $date === $today,
            'rows' => $rows,
            'targetHours' => round(WorkClock::targetSeconds() / 3600, 2),
            'askAfter' => WorkClock::ASK_AFTER,
            'answerWithin' => WorkClock::ANSWER_WITHIN,
        ]);
    }

    public function target(Request $request, PermissionService $permissions, SystemSettingService $settings): RedirectResponse
    {
        abort_unless($permissions->role($request->user()) === 'super_admin', 403);
        $data = $request->validate(['hours' => ['required', 'numeric', 'min:1', 'max:16']]);
        $settings->set('office.daily_hours', (float) $data['hours'], 'office', 'string');
        FinanceAudit::log('office.daily_hours', 'Office: work time for a full day set to '.$data['hours'].' hours.', []);

        return back()->with('success', 'Saved: a full day is '.$data['hours'].' hours of active work.');
    }
}
