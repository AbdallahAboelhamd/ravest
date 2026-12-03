<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Suspended accounts keep whatever Sanctum tokens they already hold —
 * status is only checked at login. This middleware enforces it on every
 * API request so "suspend" actually freezes the account immediately.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('sanctum') ?? $request->user('web');

        if ($user !== null && $user->status !== 'active') {
            abort(403, 'This account is suspended.');
        }

        return $next($request);
    }
}
