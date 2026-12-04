<?php

namespace App\Http\Middleware;

use App\Support\WorkHost;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/*
 * W247 MIXXTUNE_WORK_STATION (first step, before the session starts)
 * work.mixxtune.com keeps a login of its own: its session cookie belongs to that address only.
 */
class WorkHostContext
{
    public function handle(Request $request, Closure $next): Response
    {
        if (WorkHost::is($request)) {
            config(['session.domain' => null]);
        }

        return $next($request);
    }
}
