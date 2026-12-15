<?php

namespace Tests\Feature\Core;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Entities\User;
use Tests\DatabaseTestCase;

class PasswordResetTest extends DatabaseTestCase
{
    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $this->get($this->siteUrl('/forgot-password'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/ForgotPassword'));
    }

    public function test_reset_link_is_sent_and_password_can_be_reset(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post($this->siteUrl('/forgot-password'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function (object $notification) use ($user) {
            $this->get($this->siteUrl('/reset-password/').$notification->token)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('Auth/ResetPassword')->where('token', $notification->token));

            $this->post($this->siteUrl('/reset-password'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'New-password-2026',
                'password_confirmation' => 'New-password-2026',
            ])->assertSessionHasNoErrors();

            return true;
        });

        $this->assertTrue(Hash::check('New-password-2026', $user->fresh()->password));
    }
}
