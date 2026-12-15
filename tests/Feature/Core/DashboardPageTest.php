<?php

namespace Tests\Feature\Core;

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Entities\User;
use Tests\DatabaseTestCase;

class DashboardPageTest extends DatabaseTestCase
{
    public function test_super_admin_sees_dashboard_with_sidebar(): void
    {
        $this->actingAs($this->admin())
            ->get($this->siteUrl('/ar/admin'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Core/Home/Index')
                ->where('dir', 'rtl')
                ->where('auth.user.email', config('admin.email'))
                ->where('sidebar', fn ($sidebar) => str_contains(json_encode($sidebar), '"dashboard"')));
    }

    public function test_english_locale_is_ltr(): void
    {
        $this->actingAs($this->admin())
            ->get($this->siteUrl('/en/admin'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('dir', 'ltr')->where('locale', 'en'));
    }

    private function admin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }
}
