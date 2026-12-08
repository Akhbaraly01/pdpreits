<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    /**
     * Ensure the authenticated user has the required permission(s).
     *
     * Usage: Route::middleware('permission:users.manage') or
     *        Route::middleware('permission:users.manage|users.view')
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        $required = [];
        foreach ($permissions as $permission) {
            $required = array_merge($required, array_map('trim', explode(',', str_replace('|', ',', $permission))));
        }
        $required = array_unique($required);

        abort_if(
            $user === null || ! $user->hasAnyPermission($required),
            403,
            'You do not have permission to access this resource.',
        );

        return $next($request);
    }
}
