<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCanAccessSituationRoom
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(
            $request->user()?->canAccessSituationRoom() === true,
            403,
            'You do not have access to the situation room.',
        );

        return $next($request);
    }
}
