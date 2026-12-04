<?php

namespace App\Http\Middleware;

use App\Support\WorkHost;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/*
 * W247 MIXXTUNE_WORK_STATION (second step, after login is known)
 * On work.mixxtune.com only office people can be logged in (staff, Manager, Super Admin), and the
 * only screens are the Work Station and the office. Labels and artists get the ordinary
 * "wrong details" message, so the address tells nobody whether an account exists.
 */
class WorkHostGuard
{
    private const ROLES = ['staff', 'admin', 'super_admin'];

    /* pages that open on this address (prefix match, no leading slash) */
    private const ALLOW = ['work', 'office', 'notifications', 'profile', 'logout', 'login', 'email', 'impersonation', 'up'];

    public function handle(Request $request, Closure $next): Response
    {
        if (!WorkHost::is($request)) {
            return $next($request);
        }

        $user = $request->user();
        $path = trim($request->path(), '/');

        if ($user) {
            $role = strtolower(str_replace('-', '_', (string) $user->role));
            if (!in_array($role, self::ROLES, true)) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson() && !$request->header('X-Inertia')) {
                    return response()->json(['message' => 'These credentials do not match our records.'], 403);
                }

                return redirect('/login')->withErrors(['email' => 'These credentials do not match our records.']);
            }

            if ($request->isMethod('GET') && !($request->expectsJson() && !$request->header('X-Inertia'))) {
                $ok = false;
                foreach (self::ALLOW as $p) {
                    if ($path === $p || str_starts_with($path, $p.'/')) {
                        $ok = true;
                        break;
                    }
                }
                if (!$ok) {
                    return redirect('/work');
                }
            }
        } elseif ($request->isMethod('GET') && $path === '') {
            return redirect('/login');
        }

        return $next($request);
    }
}
