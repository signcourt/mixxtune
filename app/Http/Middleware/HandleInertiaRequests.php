<?php

namespace App\Http\Middleware;

use App\Services\V2\PermissionService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $permissionService = app(
            PermissionService::class
        );

        $permissionData =
            $permissionService->frontend(
                $request->user()
            );

        $branding = app(
            \App\Services\V2\SystemSettingService::class
        )->branding();

        /* W221: somebody in a distributor's tree sees that distributor's name / logo */
        $branding = app(\App\Services\V2\DistributorService::class)->brand($branding, $request->user());

        /* W247: work.mixxtune.com calls itself the Work Station */
        if (\App\Support\WorkHost::is($request)) {
            $branding['subtitle'] = 'WORK STATION';
        }

        return [
            ...parent::share($request),

            'brand' => $branding,

            'distributor' => fn () => app(\App\Services\V2\DistributorService::class)->shared($request->user()), /* W221 */

            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'panel_notice' => fn () => $request->session()->get('panel_notice'), /* W233: shown by the panel layout on every page */
                /* W59: one-time values the user pages show (were never sent, so a reset password was lost) */
                'temporary_password' => fn () => $request->session()->get('temporary_password'),
                'invitation_link' => fn () => $request->session()->get('invitation_link'),
                /* W119: the "sent for review" page after Submit (N6) */
                'submitted' => fn () => (bool) $request->session()->get('submitted'),
            ],
            /* W237: a distributor has one of his sub-labels' panels open (view only) */
            'distributorView' => fn () => $request->hasSession() && $request->session()->has('distributor_view_user_id')
                ? ['active' => true, 'owner' => (string) $request->session()->get('distributor_view_name')]
                : null,
            'impersonation' => fn () => [
                'active' => $request->session()->has(
                    'impersonator_user_id'
                ),

                'impersonator_user_id' =>
                    $request->session()->get(
                        'impersonator_user_id'
                    ),

                'impersonator_name' =>
                    $request->session()->get(
                        'impersonator_name'
                    ),

                'impersonator_email' =>
                    $request->session()->get(
                        'impersonator_email'
                    ),

                'impersonated_user_id' =>
                    $request->session()->get(
                        'impersonated_user_id'
                    ),

                'started_at' =>
                    $request->session()->get(
                        'impersonation_started_at'
                    ),
            ],

            'role' =>
                $permissionData['role'],

            'permissions' =>
                $permissionData[
                    'permissions'
                ],

            'panelPermissions' =>
                $permissionData[
                    'panelPermissions'
                ],

            'notificationCount' => fn () =>
                $request->user()
                    ? \App\Models\Support\PanelNotification::query()
                        ->where('user_id', $request->user()->id)
                        ->whereNull('read_at')
                        ->whereNull('dismissed_at')
                        ->count()
                    : 0,

            'headerNotifications' => fn () =>
                $request->user()
                    ? \App\Models\Support\PanelNotification::query()
                        ->where('user_id', $request->user()->id)
                        ->whereNull('dismissed_at')
                        ->latest('id')
                        ->limit(5)
                        ->get([
                            'id',
                            'title',
                            'message',
                            'severity',
                            'action_url',
                            'read_at',
                            'created_at',
                        ])
                        ->map(fn ($notification) => [
                            'id' => $notification->id,
                            'title' => $notification->title,
                            'message' => $notification->message,
                            'severity' => $notification->severity,
                            'action_url' => $notification->action_url,
                            'read_at' => $notification->read_at,
                            'created_at' => optional(
                                $notification->created_at
                            )->diffForHumans(),
                        ])
                        ->values()
                    : [],

            'maintenance' => \App\Http\Middleware\EnforceMaintenanceMode::state($request),

            /* MIXXTUNE_NOTIFY_TARGETED_V1: newest unread highlighted notice -> banner at the top of the panel */
            'highlightNotice' => fn () => $request->user()
                ? \App\Models\Support\PanelNotification::query()
                    ->where('user_id', $request->user()->id)
                    ->where('type', 'broadcast.manual')
                    ->whereNull('read_at')
                    ->whereNull('dismissed_at')
                    ->orderByDesc('id')
                    ->limit(20)
                    ->get(['id', 'title', 'message', 'action_url', 'severity', 'data'])
                    ->first(fn ($n) => (bool) data_get($n->data, 'highlight'))
                    ?->only(['id', 'title', 'message', 'action_url', 'severity'])
                : null,

            /* MIXXTUNE_SETTINGS_WIRED_V1: limits from Master Settings for upload screens */
            'platformRules' => fn () => $request->user() ? \App\Services\V2\PlatformRules::shared() : null,

            'auth' => [
                'user' =>
                    $request->user(),

                'role' =>
                    $permissionData['role'],

                'permissions' =>
                    $permissionData[
                        'permissions'
                    ],

                'panel_permissions' =>
                    $permissionData[
                        'panelPermissions'
                    ],

                'is_super_admin' =>
                    $permissionData[
                        'isSuperAdmin'
                    ],

                /* W279 MIXXTUNE_PAYOUT_DESK: the staff menu shows "Payouts" for people on the desk */
                'payout_desk' => fn () => \App\Services\V2\PayoutDesk::on($request->user()),

                /* W135 MIXXTUNE_IDLE_LOGOUT: the frontend idle watcher reads this */
                'idle_minutes' => fn () => $request->user()
                    ? (int) app(\App\Services\V2\SystemSettingService::class)->get('security.idle_minutes', 30)
                    : null,

                /* W95 MIXXTUNE_PANEL_MAIL: mailboxes + unread mail for the sidebar */
                'mail' => function () use ($request) {
                    try {
                        return app(\App\Services\V2\Mail\MailAccess::class)->summary($request->user());
                    } catch (\Throwable) {
                        return null;
                    }
                },

                /* W121 MIXXTUNE_WEBSITE_JOIN: new join requests waiting (Super Admin sidebar badge) */
                'join_new' => function () use ($request, $permissionData) {
                    if (!$request->user() || ($permissionData['role'] ?? null) !== 'super_admin') {
                        return 0;
                    }
                    try {
                        return \Illuminate\Support\Facades\DB::table('website_join_requests')->where('status', 'new')->count();
                    } catch (\Throwable) {
                        return 0;
                    }
                },
            ],
        ];
    }
}
