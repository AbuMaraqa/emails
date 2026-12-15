<?php

namespace Tests\Feature\Core;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Tests\DatabaseTestCase;

class ProfilePagesTest extends DatabaseTestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        // IT Admin: staff, but without any user or settings permission. Every staff user has a profile.
        $this->user = User::factory()->create(['name' => 'Staff', 'email' => 'staff@example.com', 'locale' => 'ar']);
        $this->user->assignRole(UserRole::IT_ADMIN->value);
    }

    public function test_profile_page_shows_the_signed_in_user(): void
    {
        $this->actingAs($this->user)
            ->get($this->siteUrl('/ar/admin/profile'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Core/Profile/Index')
                ->where('profile.name', 'Staff')
                ->where('profile.email', 'staff@example.com')
                ->where('profile.locale', 'ar')
                ->where('twoFactor.enabled', false)
                ->where('twoFactor.qrCodeSvg', null)
                ->missing('profile.password'));
    }

    public function test_profile_updates_name_and_locale(): void
    {
        $this->actingAs($this->user)
            ->put($this->siteUrl('/ar/admin/profile'), ['name' => 'New Name', 'locale' => 'en', 'email' => 'taken-over@example.com'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/en/admin/profile');

        $fresh = $this->user->fresh();
        $this->assertSame('New Name', $fresh->name);
        $this->assertSame('en', $fresh->locale);
        // The e-mail is the sign-in name: an admin changes it from the users page, not here.
        $this->assertSame('staff@example.com', $fresh->email);

        $this->actingAs($this->user)
            ->put($this->siteUrl('/ar/admin/profile'), ['name' => 'New Name', 'locale' => 'fr'])
            ->assertSessionHasErrors('locale');
    }

    public function test_avatar_is_uploaded_and_removed(): void
    {
        Storage::fake('media');

        $this->actingAs($this->user)
            ->put($this->siteUrl('/ar/admin/profile'), [
                'name' => 'Staff',
                'locale' => 'ar',
                'avatar' => UploadedFile::fake()->image('a.png', 1200, 900),
            ])
            ->assertSessionHasNoErrors();

        $media = $this->user->fresh()->getFirstMedia('avatar');
        $this->assertNotNull($media);
        // Re-encoded by ImageService: a new WebP file without the upload's metadata, not larger than 512px.
        $this->assertSame('image/webp', $media->mime_type);
        [$width, $height] = getimagesize($media->getPath());
        $this->assertLessThanOrEqual(512, max($width, $height));

        $this->actingAs($this->user)
            ->get($this->siteUrl('/ar/admin/profile'))
            ->assertInertia(fn (Assert $page) => $page->has('profile.avatar', 1));

        $this->actingAs($this->user)
            ->put($this->siteUrl('/ar/admin/profile'), ['name' => 'Staff', 'locale' => 'ar', 'remove_avatar' => true])
            ->assertSessionHasNoErrors();

        $this->assertNull($this->user->fresh()->getFirstMedia('avatar'));
    }

    public function test_avatar_must_be_a_small_image(): void
    {
        Storage::fake('media');

        $this->actingAs($this->user)
            ->put($this->siteUrl('/ar/admin/profile'), [
                'name' => 'Staff',
                'locale' => 'ar',
                'avatar' => UploadedFile::fake()->create('a.pdf', 1, 'application/pdf'),
            ])
            ->assertSessionHasErrors('avatar');

        $this->actingAs($this->user)
            ->put($this->siteUrl('/ar/admin/profile'), [
                'name' => 'Staff',
                'locale' => 'ar',
                'avatar' => UploadedFile::fake()->image('big.jpg')->size(2049),
            ])
            ->assertSessionHasErrors('avatar');
    }

    public function test_password_change_requires_current_password(): void
    {
        $this->actingAs($this->user)
            ->put($this->siteUrl('/ar/admin/profile/password'), [
                'current_password' => 'wrong-password',
                'password' => 'New-password-2026',
                'password_confirmation' => 'New-password-2026',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('password', $this->user->fresh()->password));

        $this->actingAs($this->user)
            ->put($this->siteUrl('/ar/admin/profile/password'), [
                'current_password' => 'password',
                'password' => 'New-password-2026',
                'password_confirmation' => 'Something-else-2026',
            ])
            ->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('password', $this->user->fresh()->password));
    }

    public function test_password_change_ends_the_other_sessions(): void
    {
        $sessions = (string) config('session.table', 'sessions');
        DB::table($sessions)->insert([
            ['id' => 'other-device', 'user_id' => $this->user->id, 'ip_address' => '10.0.0.2', 'user_agent' => 'Phone', 'payload' => '', 'last_activity' => time()],
            ['id' => 'someone-else', 'user_id' => User::factory()->create()->id, 'ip_address' => '10.0.0.3', 'user_agent' => 'PC', 'payload' => '', 'last_activity' => time()],
        ]);
        $rememberToken = $this->user->remember_token;

        $this->actingAs($this->user)
            ->put($this->siteUrl('/ar/admin/profile/password'), [
                'current_password' => 'password',
                'password' => 'New-password-2026',
                'password_confirmation' => 'New-password-2026',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/ar/admin/profile');

        $fresh = $this->user->fresh();
        $this->assertTrue(Hash::check('New-password-2026', $fresh->password));
        $this->assertNotSame($rememberToken, $fresh->remember_token);
        $this->assertDatabaseMissing($sessions, ['id' => 'other-device']);
        $this->assertDatabaseHas($sessions, ['id' => 'someone-else']);

        // This device stays signed in, and the change is audited without the password.
        $this->actingAs($fresh)->get($this->siteUrl('/ar/admin/profile'))->assertOk();
        $this->assertDatabaseHas('activity_log', ['subject_id' => $this->user->id, 'event' => 'password-changed']);
        $this->assertStringNotContainsString('New-password', DB::table('activity_log')->get()->toJson());
    }

    public function test_non_staff_user_does_not_reach_the_profile(): void
    {
        $employee = User::factory()->create();
        $employee->assignRole(UserRole::EMPLOYEE->value);

        $this->get($this->siteUrl('/ar/admin/profile'))->assertRedirect(route('login'));
        $this->actingAs($employee)->get($this->siteUrl('/ar/admin/profile'))->assertForbidden();
    }
}
