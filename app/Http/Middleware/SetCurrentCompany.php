<?php

namespace App\Http\Middleware;

use App\Exceptions\CompanySuspendedException;
use Closure;
use Illuminate\Http\Request;
use Modules\Company\Entities\Company;
use Modules\Core\Support\CurrentCompany;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the session's current company valid on every admin request. Anyone but a Super Admin
 * always works in one of their own companies (the only one, or the first when the session holds
 * another, or one suspended since); a Super Admin may have none ("All companies") or any company
 * that exists. Someone whose companies are all suspended gets a 403 that says so.
 */
class SetCurrentCompany
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            $current = app(CurrentCompany::class);
            $id = $current->id();
            $allowed = $current->allowedIds($user);

            if ($allowed === null) {
                $id = $id !== null && Company::query()->whereKey($id)->exists() ? $id : null;
            } elseif (count($allowed) === 1 || ! in_array($id, $allowed, true)) {
                $id = $allowed[0] ?? null;
            }

            if ($id !== $current->id()) {
                $current->set($id);
            }

            if ($user->isSuspendedWithItsCompanies()) {
                throw new CompanySuspendedException;
            }
        }

        return $next($request);
    }
}
