<?php

namespace App\Http\Middleware;

use App\Services\WorkspaceTrial;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceWorkspaceTrial
{
    public function handle(Request $request, Closure $next): Response
    {
        $trial = app(WorkspaceTrial::class);
        $user = $request->user();

        if ($user !== null) {
            $trial->startForAdministrator($user);
        }

        if (! $request->isMethodSafe() && ! $request->routeIs('api.v1.auth.logout', 'api.v1.auth.logout-all', 'api.v1.auth.change-password') && $trial->isReadOnly()) {
            abort(403, 'Your Business trial has ended. This workspace is read-only.');
        }

        return $next($request);
    }
}
