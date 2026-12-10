<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pass when the user holds one of the listed roles OR any of the listed
 * permissions. Built-in roles keep working exactly as before, while custom
 * roles and per-user temporary grants (which have no built-in role) can
 * reach the page through the permission they were actually granted.
 *
 * Usage: Route::middleware('role-permission:super_admin,admin|analytics.analytics.view')
 * Roles come before the first '|'; everything after belongs to permissions.
 */
class EnsureRoleOrPermission
{
    public function handle(Request $request, Closure $next, string ...$segments): Response
    {
        $user = $request->user();

        $roles = [];
        $permissions = [];
        $inPermissions = false;

        foreach ($segments as $segment) {
            $parts = explode('|', $segment);

            foreach ($parts as $index => $part) {
                if ($index > 0 || $inPermissions) {
                    $inPermissions = true;
                    $permissions[] = trim($part);
                } elseif (trim($part) !== '') {
                    $roles = array_merge($roles, array_map('trim', explode(',', $part)));
                }
            }
        }

        $hasRole = $user !== null && in_array($user->activeRole()?->value, array_unique($roles), true);
        $hasPermission = $user !== null && $permissions !== [] && $user->hasAnyPermission($permissions);

        abort_if(
            $user === null || (! $hasRole && ! $hasPermission),
            403,
            'You do not have the required role or permission to access this resource.',
        );

        return $next($request);
    }
}
