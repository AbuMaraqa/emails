<?php

namespace App\Http\Controllers\Auth;

use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Http\Controllers\NewPasswordController as FortifyNewPasswordController;

/**
 * Fortify's reset form, which also takes the token of an employee invitation. Invitations live in a
 * broker of their own with a longer life; any other token goes to the normal broker and its hour.
 */
class NewPasswordController extends FortifyNewPasswordController
{
    protected function broker(): PasswordBroker
    {
        $invitations = Password::broker('invitations');
        $token = request()->input('token');
        $user = is_string($token) ? $invitations->getUser(request()->only('email')) : null;

        return $user !== null && $invitations->tokenExists($user, $token) ? $invitations : parent::broker();
    }
}
