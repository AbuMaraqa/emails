<?php

namespace Tests\Feature\Core;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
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

    /**
     * Whoever knew the old password is signed out everywhere, and the reset is audited without
     * any value.
     */
    public function test_reset_by_link_ends_sessions_and_is_audited(): void
    {
        $user = User::factory()->create(['remember_token' => 'old-remember-token']);
        DB::table('sessions')->insert([
            'id' => 'stolen-session',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Test',
            'payload' => base64_encode(serialize([])),
            'last_activity' => now()->getTimestamp(),
        ]);

        $this->post($this->siteUrl('/reset-password'), [
            'token' => Password::createToken($user),
            'email' => $user->email,
            'password' => 'New-password-2026',
            'password_confirmation' => 'New-password-2026',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('New-password-2026', $user->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertNotSame('old-remember-token', $user->fresh()->remember_token);
        $this->assertDatabaseHas('activity_log', ['subject_id' => $user->id, 'event' => 'password-reset-by-link']);

        $rows = DB::table('activity_log')->where('subject_id', $user->id)->get();
        $logged = $rows->map(fn ($row) => $row->attribute_changes.' '.$row->properties)->implode("\n");
        $this->assertStringNotContainsString('password', $logged);
        $this->assertStringNotContainsString('remember_token', $logged);
        $this->assertStringNotContainsString('New-password', $rows->map(fn ($row) => json_encode($row))->implode("\n"));
    }
}
