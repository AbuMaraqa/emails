<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin panel is for staff only: anyone with a role other than Employee, custom roles included
 * (User::isStaff). An employee, or a user with no role, gets 403. Guests pass: `auth` handles them.
 */
class EnsureStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_if($user && ! $user->isStaff(), 403);

        return $next($request);
    }
}
