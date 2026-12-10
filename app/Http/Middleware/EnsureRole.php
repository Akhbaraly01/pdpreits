<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /**
     * Ensure the authenticated user has one of the required roles.
     *
     * Usage: Route::middleware('role:super_admin,admin') or
     *        Route::middleware('role:super_admin|admin')
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        $required = [];
        foreach ($roles as $role) {
            $required = array_merge($required, array_map('trim', explode(',', str_replace('|', ',', $role))));
        }
        $required = array_unique($required);

        abort_if(
            $user === null || ! in_array($user->activeRole()?->value, $required, true),
            403,
            'You do not have the required role to access this resource.',
        );

        return $next($request);
    }
}
