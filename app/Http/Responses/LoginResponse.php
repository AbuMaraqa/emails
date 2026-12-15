<?php

namespace App\Http\Responses;

use Laravel\Fortify\Http\Responses\LoginResponse as FortifyLoginResponse;

/**
 * After login, staff land on the admin (route `dashboard`, /{locale}/admin) in the
 * current locale, unless they were on their way to another page. An employee with an
 * employee record lands on their own area (/{locale}/me).
 */
class LoginResponse extends FortifyLoginResponse
{
    public function toResponse($request)
    {
        if ($request->wantsJson()) {
            return parent::toResponse($request);
        }

        return HomeRedirect::for($request);
    }
}
