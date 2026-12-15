<?php

namespace App\Http\Responses;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Where a user lands once signed in. A user who is not staff but is linked to an employee goes to
 * their own area (/{locale}/me), never to a page they were on their way to: those are admin pages.
 * So does one whose company is suspended: that page says so.
 * Everyone else goes to the admin, or to the page they were on their way to; an employee account
 * with no employee behind it gets the admin's 403 page, which offers to sign out.
 */
class HomeRedirect
{
    public static function for(Request $request): RedirectResponse
    {
        $user = $request->user();
        $locale = app()->getLocale();

        if ($user && ! $user->isStaff() && ($user->employee ?? $user->employeeOfSuspendedCompany()) !== null) {
            $request->session()->forget('url.intended');

            return redirect()->route('me.index', ['locale' => $locale]);
        }

        return redirect()->intended(route('dashboard', ['locale' => $locale]));
    }
}
