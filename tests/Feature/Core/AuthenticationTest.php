<?php

namespace Tests\Feature\Core;

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserStatus;
use Tests\DatabaseTestCase;

class AuthenticationTest extends DatabaseTestCase
{
    public function test_login_screen_can_be_rendered(): void
    {
        $this->get($this->siteUrl('/login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
    }

    public function test_admin_signs_in_with_spaces_and_capitals_in_email(): void
    {
        $this->post($this->siteUrl('/login'), [
            'email' => '  ADMIN@Admin.COM ',
            'password' => 'testing-password',
        ])->assertRedirect('/ar/admin');

        $this->assertAuthenticated();
    }

    public function test_inactive_user_cannot_sign_in(): void
    {
        $user = User::factory()->create(['status' => UserStatus::INACTIVE]);

        $this->post($this->siteUrl('/login'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => __('This account is disabled.')]);

        $this->assertGuest();
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->post($this->siteUrl('/login'), ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_is_throttled_after_five_attempts(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $attempt) {
            $this->post($this->siteUrl('/login'), ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $this->post($this->siteUrl('/login'), ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(429);

        $this->assertGuest();
    }

    public function test_users_can_sign_out(): void
    {
        $this->actingAs(User::factory()->create())->post($this->siteUrl('/logout'));

        $this->assertGuest();
    }
}
