<?php

namespace App\Actions\Fortify;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;
use Modules\Core\Entities\User;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and reset the user's forgotten password.
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        $user->forceFill([
            'password' => Hash::make($input['password']),
        ])->save();

        // Whoever knew the old password is signed out everywhere; the reset is audited without values.
        $user->endSessions();

        // An invitation still waiting would open the account for days after this.
        Password::broker('invitations')->deleteToken($user);

        activity(class_basename($user))
            ->performedOn($user)
            ->causedBy($user)
            ->event('password-reset-by-link')
            ->log('The password of this account was reset from an e-mailed link');
    }
}
