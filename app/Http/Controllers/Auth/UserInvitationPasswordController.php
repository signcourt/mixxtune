<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class UserInvitationPasswordController extends Controller
{
    public function create(
        Request $request
    ): Response|RedirectResponse {
        $userId = $request->session()->get(
            'invited_user_id'
        );

        if (! $userId) {
            return redirect()->route(
                'single.invitation.invalid'
            );
        }

        $user = User::query()
            ->where('id', $userId)
            ->whereIn(
                'role',
                ['admin', 'label', 'artist', 'staff' /* W250 */]
            )
            ->first();

        if (! $user) {
            $request->session()->forget(
                'invited_user_id'
            );

            return redirect()->route(
                'single.invitation.invalid'
            );
        }

        return Inertia::render(
            'Auth/UserSetPassword',
            [
                'invitedUser' => [
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'role' => $user->role,
                ],
            ]
        );
    }

    public function store(
        Request $request
    ): RedirectResponse {
        $userId = $request->session()->get(
            'invited_user_id'
        );

        if (! $userId) {
            return redirect()->route(
                'single.invitation.invalid'
            );
        }

        $validated = $request->validate([
            'password' => [
                'required',
                'confirmed',
                Password::min(8)
                    ->letters()
                    ->numbers(),
            ],
        ]);

        $user = User::query()
            ->where('id', $userId)
            ->whereIn(
                'role',
                ['admin', 'label', 'artist', 'staff' /* W250 */]
            )
            ->firstOrFail();

        $user->forceFill([
            'password' =>
                $validated['password'],
            'email_verified_at' =>
                $user->email_verified_at ?? now(),
            'invitation_status' =>
                'accepted',
            'invitation_accepted_at' =>
                $user->invitation_accepted_at
                ?? now(),
            'invitation_token' =>
                null,
            'invitation_error' =>
                null,
            'password_set_at' =>
                now(),
            /* W59: accepting an old invite never re-opens a suspended account */
            'account_status' =>
                in_array((string) $user->account_status, \App\Http\Middleware\EnsureAccountActive::BLOCKED, true)
                    ? $user->account_status
                    : 'active',
            'last_login_at' =>
                now(),
        ])->save();

        $request->session()->forget(
            'invited_user_id'
        );

        Auth::login(
            $user,
            true
        );

        $request->session()->regenerate();

        $dashboardUrl = match ($user->role) {
            'super_admin' =>
                '/super-admin/dashboard',

            'admin' =>
                '/admin/dashboard',

            'label' =>
                '/label/dashboard',

            'artist' =>
                '/artist/dashboard',

            /* W250: office staff land on the Work Station */
            'staff' =>
                '/work',

            default =>
                '/',
        };

        return redirect()->to(
            $dashboardUrl
        );
    }
}
