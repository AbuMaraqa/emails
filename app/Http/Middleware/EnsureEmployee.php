<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The employee area (/me) is for a user linked to an active employee record (User::employee).
 * Anyone else, staff and employees who left included, gets 403. Guests pass: `auth` handles them.
 */
class EnsureEmployee
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_if($user && ($user->isStaff() || ! $user->employee?->isActive()), 403);

        return $next($request);
    }
}
