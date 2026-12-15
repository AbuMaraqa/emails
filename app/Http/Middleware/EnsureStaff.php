<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin panel is for staff only: Super Admin, Company Admin and IT Admin. Any other signed-in
 * user (an employee) gets 403. Guests pass: `auth` handles them.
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
