<?php

namespace Tests\Feature\Core;

use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use PragmaRX\Google2FA\Google2FA;
use Tests\DatabaseTestCase;

class TwoFactorAuthenticationSettingsTest extends DatabaseTestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['email' => 'staff@example.com']);
        $this->user->assignRole(UserRole::IT_ADMIN->value);
    }

    public function test_two_factor_can_be_enabled_confirmed_and_disabled(): void
    {
        $this->enable();

        $user = $this->user->fresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertFalse($user->hasEnabledTwoFactorAuthentication());

        // During setup, after the password was confirmed, the page carries the QR code and key.
        $this->actingAs($this->user)
            ->get($this->siteUrl('/ar/admin/profile'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('twoFactor.enabled', false)
                ->whereNot('twoFactor.qrCodeSvg', null)
                ->whereNot('twoFactor.secretKey', null)
                ->where('twoFactor.recoveryCodes', null));

        // The recovery codes are shown once, right after confirming.
        $this->followingRedirects();
        $this->confirm()->assertInertia(fn (Assert $page) => $page
            ->where('twoFactor.enabled', true)
            ->has('twoFactor.recoveryCodes', 8)
            ->where('twoFactor.qrCodeSvg', null));
        $this->followRedirects = false;

        $this->assertTrue($this->user->fresh()->hasEnabledTwoFactorAuthentication());

        $this->actingAs($this->user)
            ->get($this->siteUrl('/ar/admin/profile'))
            ->assertInertia(fn (Assert $page) => $page->where('twoFactor.enabled', true)->where('twoFactor.recoveryCodes', null));

        // Turning it off needs the password.
        $this->actingAs($this->user)
            ->delete($this->siteUrl('/ar/admin/profile/two-factor'), ['password' => 'wrong'])
            ->assertSessionHasErrors('password');
        $this->assertTrue($this->user->fresh()->hasEnabledTwoFactorAuthentication());

        $this->actingAs($this->user)
            ->delete($this->siteUrl('/ar/admin/profile/two-factor'), ['password' => 'password'])
            ->assertSessionHasNoErrors();

        $this->assertNull($this->user->fresh()->two_factor_secret);
        $this->assertFalse($this->user->fresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_enabling_needs_the_right_password(): void
    {
        $this->actingAs($this->user)
            ->post($this->siteUrl('/ar/admin/profile/two-factor'), ['password' => 'wrong'])
            ->assertSessionHasErrors('password');

        $this->assertNull($this->user->fresh()->two_factor_secret);
    }

    public function test_the_setup_secret_needs_a_recently_confirmed_password(): void
    {
        $this->enable();
        session()->forget('auth.password_confirmed_at');

        $this->actingAs($this->user)
            ->get($this->siteUrl('/ar/admin/profile'))
            ->assertInertia(fn (Assert $page) => $page->where('twoFactor.qrCodeSvg', null)->where('twoFactor.secretKey', null));
    }

    public function test_a_wrong_code_is_an_error_on_the_code_field(): void
    {
        $this->enable();

        $this->actingAs($this->user)
            ->post($this->siteUrl('/ar/admin/profile/two-factor/confirm'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertFalse($this->user->fresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_recovery_codes_can_be_regenerated(): void
    {
        $this->enable();
        $this->confirm();

        $before = $this->user->fresh()->recoveryCodes();

        $this->actingAs($this->user)
            ->post($this->siteUrl('/ar/admin/profile/two-factor/recovery-codes'), ['password' => 'password'])
            ->assertSessionHasNoErrors();

        $after = $this->user->fresh()->recoveryCodes();

        $this->assertCount(8, $after);
        $this->assertCount(8, array_diff($before, $after));
    }

    public function test_login_with_two_factor_asks_for_code(): void
    {
        $this->enable();
        $this->confirm();

        auth()->guard('web')->logout();

        $this->post($this->siteUrl('/login'), ['email' => 'staff@example.com', 'password' => 'password'])
            ->assertRedirect($this->siteUrl('/two-factor-challenge'));

        $this->assertGuest();

        // The code from the app was just used to confirm the setup, and Fortify refuses a code twice:
        // a recovery code signs in instead.
        $this->post($this->siteUrl('/two-factor-challenge'), ['recovery_code' => $this->user->fresh()->recoveryCodes()[0]])
            ->assertRedirect('/ar/admin');

        $this->assertAuthenticatedAs($this->user);
    }

    public function test_two_factor_routes_are_throttled(): void
    {
        foreach (range(1, 10) as $attempt) {
            $this->actingAs($this->user)->post($this->siteUrl('/ar/admin/profile/two-factor'), ['password' => 'wrong']);
        }

        $this->actingAs($this->user)
            ->post($this->siteUrl('/ar/admin/profile/two-factor'), ['password' => 'password'])
            ->assertStatus(429);
    }

    private function enable(): void
    {
        $this->actingAs($this->user)
            ->post($this->siteUrl('/ar/admin/profile/two-factor'), ['password' => 'password'])
            ->assertSessionHasNoErrors();
    }

    private function confirm(): TestResponse
    {
        $code = (new Google2FA)->getCurrentOtp(decrypt($this->user->fresh()->two_factor_secret));

        return $this->actingAs($this->user)
            ->post($this->siteUrl('/ar/admin/profile/two-factor/confirm'), ['code' => $code]);
    }
}
