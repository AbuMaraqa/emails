<?php

namespace Tests\Feature\Signature;

use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Support\CurrentCompany;
use Modules\Mail\Enums\AccountType;
use Modules\Signature\Entities\Signature;
use Modules\Signature\Entities\Template;
use Modules\Signature\Enums\TemplateStatus;
use Modules\Signature\Support\SignatureSettings;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesSignatures;
use Tests\DatabaseTestCase;

/**
 * The template pages: a Company Admin works on the templates of their company and only looks at,
 * copies and uses the shared ones; a Super Admin writes both.
 */
class TemplatePagesTest extends DatabaseTestCase
{
    use MakesSignatures;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        Storage::fake('media-private');
    }

    public function test_index_lists_own_and_shared_templates(): void
    {
        $company = $this->makeCompany('Mazaya');
        $foreign = $this->makeCompany('Other');
        $this->makeTemplate($company, 'Own');
        $this->makeTemplate($foreign, 'Foreign');
        $shared = $this->makeTemplate(null, 'Shared');
        $shared->publish($this->superAdmin());

        // Both companies use the shared one: each sees how many of its own accounts do.
        foreach ([$company, $foreign, $foreign] as $i => $user) {
            $user->update(['signature_template_id' => $shared->id]);
            $this->makeAccount($this->makeDomain($user, "d{$i}.ps"), 'info');
        }

        $this->actingAs($this->companyAdmin($company))
            ->get($this->siteUrl('/ar/admin/templates?sort=name'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Signature/Template/Index')
                ->where('table.meta.total', 2)
                ->where('table.data.0.name', 'Own')
                ->where('table.data.0.is_shared', false)
                ->where('table.data.0.can_update', true)
                ->where('table.data.0.status_label', 'مسودة')
                ->where('table.data.1.name', 'Shared')
                ->where('table.data.1.can_update', false)
                ->where('table.data.1.can_delete', false)
                ->where('table.data.1.version', 1)
                ->where('table.data.1.accounts_count', 1));

        $this->actingAs($this->superAdmin())
            ->withSession([CurrentCompany::SESSION_KEY => null])
            ->get($this->siteUrl('/ar/admin/templates?sort=name'))
            ->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 3)->where('table.data.2.accounts_count', 3));

        // An IT Admin has no business here.
        $itAdmin = User::factory()->create();
        $itAdmin->assignRole(UserRole::IT_ADMIN->value);
        $itAdmin->companies()->attach($company->id);
        $this->actingAs($itAdmin)->get($this->siteUrl('/ar/admin/templates'))->assertForbidden();
    }

    public function test_a_long_list_of_templates_asks_no_more_than_a_short_one(): void
    {
        $company = $this->makeCompany('Mazaya');
        $domain = $this->makeDomain($company, 'mazayaco.ps');
        $admin = $this->companyAdmin($company);
        $add = function (int $from, int $to) use ($company, $domain): void {
            foreach (range($from, $to) as $i) {
                $template = $this->makeTemplate($company, "Template {$i}");
                $template->publish($this->superAdmin());
                $this->makeAccount($domain, "e{$i}", ['employee_id' => $this->makeEmployee($company, "Employee {$i}", 'Test', ['signature_template_id' => $template->id])->id]);
            }
        };
        $count = fn () => $this->countQueries($admin, '/ar/admin/templates?perPage=50');

        $add(1, 5);
        $count();
        $few = $count();
        $add(6, 50);

        $this->assertSame($few, $count());
        $this->actingAs($admin)->get($this->siteUrl('/ar/admin/templates?perPage=50'))
            ->assertInertia(fn (Assert $page) => $page->where('table.data', fn ($rows) => count($rows) === 50 && collect($rows)->every(fn ($row) => $row['accounts_count'] === 1)));
    }

    public function test_company_admin_adds_and_edits_a_template(): void
    {
        $company = $this->makeCompany('Mazaya');
        $admin = $this->companyAdmin($company);

        $this->actingAs($admin)->get($this->siteUrl('/ar/admin/templates/add'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Signature/Template/Add')
                ->where('companyId', $company->id)
                ->where('canShare', false)
                ->has('layouts', 3)
                ->where('defaults.show.photo', true));

        $response = $this->actingAs($admin)->post($this->siteUrl('/ar/admin/templates'), $this->form(['company_id' => $company->id, 'assign_to_company' => true]))->assertSessionHasNoErrors();
        $template = Template::withoutCompanyScope()->sole();
        $response->assertRedirect("/ar/admin/templates/{$template->id}/edit");

        $this->assertSame($company->id, $template->company_id);
        $this->assertSame($admin->id, $template->created_by);
        $this->assertSame(TemplateStatus::DRAFT, $template->status);
        $this->assertSame('#AABBCC', $template->settings['primary_color']);
        $this->assertSame($template->id, $company->fresh()->signature_template_id);

        $this->actingAs($admin)->get($this->siteUrl("/ar/admin/templates/{$template->id}/edit"))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Signature/Template/Edit')
                ->where('template.name', 'Main')
                ->where('template.settings.primary_color', '#AABBCC')
                ->where('template.has_unpublished_changes', true)
                ->where('can.update', true)
                ->where('assignments.company', true)
                ->where('company.id', $company->id)
                ->has('versions', 0));

        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/templates/{$template->id}"), $this->form(['name' => 'Second', 'layout' => 'compact', 'revision' => $template->fresh()->revision()]))
            ->assertSessionHasNoErrors();
        $this->assertSame(['Second', 'compact', TemplateStatus::DRAFT], [$template->fresh()->name, $template->fresh()->layout, $template->fresh()->status]);

        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/templates/{$template->id}"), $this->form(['name' => '', 'layout' => '../secret', 'settings' => ['primary_color' => 'red', 'photo_shape' => 'star', 'slogan' => ['ar' => str_repeat('أ', 201)]]]))
            ->assertSessionHasErrors(['name', 'layout', 'settings.primary_color', 'settings.photo_shape', 'settings.slogan.ar']);

        // A second template does not take the company from the one it has.
        $template->publish($admin);
        $this->actingAs($admin)->post($this->siteUrl('/ar/admin/templates'), $this->form(['company_id' => $company->id, 'assign_to_company' => true]))->assertSessionHasNoErrors();
        $this->assertSame($template->id, $company->fresh()->signature_template_id);
    }

    public function test_a_template_goes_only_where_its_author_reaches(): void
    {
        $company = $this->makeCompany('Mazaya');
        $foreign = $this->makeCompany('Other');
        $admin = $this->companyAdmin($company);
        $store = fn (User $user, array $values) => $this->actingAs($user)->post($this->siteUrl('/ar/admin/templates'), $this->form($values));

        $store($admin, ['shared' => true])->assertSessionHasErrors('shared');
        $store($admin, ['company_id' => $foreign->id])->assertSessionHasErrors('company_id');
        $store($admin, [])->assertSessionHasErrors('company_id');
        $this->assertSame(0, Template::withoutCompanyScope()->count());

        // Another tab switched company since the page was opened.
        $both = $this->companyAdmin($company, $foreign);
        $this->withSession([CurrentCompany::SESSION_KEY => $foreign->id]);
        $store($both, ['company_id' => $company->id])->assertSessionHasErrors('company_id');

        $this->withSession([CurrentCompany::SESSION_KEY => null]);
        $store($this->superAdmin(), ['shared' => true])->assertSessionHasNoErrors();
        $this->assertNull(Template::withoutCompanyScope()->sole()->company_id);
        $store($this->superAdmin(), ['company_id' => $foreign->id])->assertSessionHasNoErrors();
        $this->assertSame($foreign->id, Template::withoutCompanyScope()->latest('id')->first()->company_id);
    }

    public function test_company_admin_opens_and_copies_a_shared_template_but_does_not_change_it(): void
    {
        $company = $this->makeCompany('Mazaya');
        $shared = $this->makeTemplate(null, 'Shared', ['layout' => 'compact']);
        $shared->publish($this->superAdmin());
        $admin = $this->companyAdmin($company);
        $url = $this->siteUrl("/ar/admin/templates/{$shared->id}");

        $this->actingAs($admin)->get("{$url}/edit")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can.update', false)->where('can.publish', false)->where('can.assign', true));

        $this->actingAs($admin)->put($url, $this->form())->assertForbidden();
        $this->actingAs($admin)->post("{$url}/publish")->assertForbidden();
        $this->actingAs($admin)->post("{$url}/rollback", ['version_id' => $shared->current_version_id])->assertForbidden();
        $this->actingAs($admin)->put("{$url}/archive")->assertForbidden();
        $this->actingAs($admin)->delete($url)->assertForbidden();

        $this->actingAs($admin)->post("{$url}/duplicate", ['company_id' => $company->id])->assertSessionHasNoErrors();
        $copy = Template::withoutCompanyScope()->latest('id')->first();
        $this->assertSame([$company->id, 'compact', TemplateStatus::DRAFT, null], [$copy->company_id, $copy->layout, $copy->status, $copy->current_version_id]);
        $this->assertNotSame('Shared', $copy->name);
    }

    public function test_publish_and_rollback_from_the_page(): void
    {
        $company = $this->makeCompany('Mazaya');
        $template = $this->makeTemplate($company);
        $company->update(['signature_template_id' => $template->id]);
        $this->makeAccount($this->makeDomain($company, 'mazayaco.ps'), 'info');
        $admin = $this->companyAdmin($company);
        $url = $this->siteUrl("/ar/admin/templates/{$template->id}");

        // Before publishing the page says how many accounts will change.
        $this->actingAs($admin)->get("{$url}/edit")->assertInertia(fn (Assert $page) => $page->where('affectedAccounts', 1));

        $this->actingAs($admin)->post("{$url}/publish", ['revision' => $template->fresh()->revision()])->assertSessionHas('success');
        $this->assertSame(1, Signature::count());
        $first = $template->fresh()->current_version_id;

        $this->actingAs($admin)->put($url, $this->form(['layout' => 'logo-side', 'revision' => $template->fresh()->revision()]))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("{$url}/publish", ['revision' => $template->fresh()->revision()])->assertSessionHas('success');
        $this->actingAs($admin)->post("{$url}/rollback", ['version_id' => $first])->assertSessionHas('success');

        $this->actingAs($admin)->get("{$url}/edit")->assertInertia(fn (Assert $page) => $page
            ->has('versions', 3)
            ->where('versions.0.version', 3)
            ->where('versions.0.is_current', true)
            ->where('versions.0.published_by', $admin->name)
            ->where('template.layout', 'photo-side')
            ->where('template.has_unpublished_changes', false));

        $other = $this->makeTemplate($company, 'Other');
        $this->actingAs($admin)->post("{$url}/rollback", ['version_id' => $other->publish($admin)->id])->assertSessionHasErrors('version_id');

        // Each step is in the log of the company, and only there.
        $this->actingAs($admin)->get($this->siteUrl('/ar/admin/activity-log?filter[log_name]=Template'))
            ->assertInertia(fn (Assert $page) => $page->where('table.data', fn ($rows) => collect($rows)->pluck('event')->contains('rolled-back') && collect($rows)->every(fn ($row) => $row['subject'] === 'قالب توقيع')));
        $this->actingAs($this->companyAdmin($this->makeCompany('Elsewhere')))->get($this->siteUrl('/ar/admin/activity-log?filter[log_name]=Template'))
            ->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 0));
    }

    public function test_assigning_gives_and_takes(): void
    {
        $company = $this->makeCompany('Mazaya');
        $department = $this->makeDepartment($company, 'Sales');
        $employee = $this->makeEmployee($company, 'Shadi');
        $domain = $this->makeDomain($company, 'mazayaco.ps');
        $template = $this->makeTemplate($company);
        $template->publish($this->superAdmin());
        $admin = $this->companyAdmin($company);
        $assign = fn (Template $template, array $targets) => $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/templates/{$template->id}/assignments"), ['company_id' => $company->id, 'company' => false, 'departments' => [], 'domains' => [], 'employees' => [], ...$targets]);

        $assign($template, ['departments' => [$department->id], 'employees' => [$employee->id], 'domains' => [$domain->id]])->assertSessionHasNoErrors();
        $this->assertSame([null, $template->id, $template->id, $template->id], [$company->fresh()->signature_template_id, $department->fresh()->signature_template_id, $employee->fresh()->signature_template_id, $domain->fresh()->signature_template_id]);

        $assign($template, ['company' => true])->assertSessionHasNoErrors();
        $this->assertSame([$template->id, null, null, null], [$company->fresh()->signature_template_id, $department->fresh()->signature_template_id, $employee->fresh()->signature_template_id, $domain->fresh()->signature_template_id]);

        // A draft may wait where there is none; it does not push out a published one.
        $draft = $this->makeTemplate($company, 'Draft');
        $assign($draft, ['departments' => [$department->id]])->assertSessionHasNoErrors();
        $assign($draft, ['company' => true])->assertSessionHasErrors('company');
        $this->assertSame($template->id, $company->fresh()->signature_template_id);

        // Taking a template off leaves the others' places alone.
        $assign($template, [])->assertSessionHasNoErrors();
        $this->assertNull($company->fresh()->signature_template_id);
        $this->assertSame($draft->id, $department->fresh()->signature_template_id);

        $this->assertTrue(Activity::query()->where('subject_type', $company->getMorphClass())->where('attribute_changes->attributes->signature_template_id', $template->id)->where('causer_id', $admin->id)->exists());
    }

    public function test_preview_draws_unsaved_settings_and_saves_nothing(): void
    {
        $company = $this->makeCompany('Mazaya');
        $employee = $this->makeEmployee($company, 'Shadi', '<script>alert(1)</script>');
        $domain = $this->makeDomain($company, 'mazayaco.ps');
        $this->makeAccount($domain, 'shadi', ['employee_id' => $employee->id]);
        $template = $this->makeTemplate($company);
        $admin = $this->companyAdmin($company);
        $url = $this->siteUrl("/ar/admin/templates/{$template->id}/preview");

        $html = $this->actingAs($admin)->postJson($url, ['locale' => 'ar', 'employee_id' => $employee->id, 'layout' => 'compact', 'settings' => ['primary_color' => '#00AA00']])
            ->assertOk()->assertJsonPath('example', false)->json('html');
        $this->assertStringContainsString('#00AA00', $html);
        $this->assertStringContainsString('shadi@mazayaco.ps', $html);
        $this->assertStringNotContainsString('<script', $html);

        // A shared mailbox they answer for is signed by the company: it is not their address.
        $other = $this->makeEmployee($company, 'Ali');
        $this->makeAccount($domain, 'info', ['employee_id' => $other->id, 'type' => AccountType::SHARED]);
        $html = $this->actingAs($admin)->postJson($url, ['locale' => 'ar', 'employee_id' => $other->id])->assertOk()->json('html');
        $this->assertStringNotContainsString('info@mazayaco.ps', $html);

        // The example, in the company's name; a colour half typed is the company's own meanwhile.
        $html = $this->actingAs($admin)->postJson($url, ['locale' => 'en', 'settings' => ['primary_color' => '#00']])->assertOk()->assertJsonPath('example', true)->json('html');
        $this->assertStringContainsString('Employee Name', $html);
        $this->assertStringContainsString('Mazaya', $html);
        $this->assertStringContainsString('#1B2A5E', $html);

        $this->assertSame('photo-side', $template->fresh()->layout);
        $this->assertSame(0, Signature::count());

        // Before there is a template: the add page.
        $this->actingAs($admin)->postJson($this->siteUrl('/ar/admin/templates/preview'), ['locale' => 'ar', 'layout' => 'logo-side', 'company_id' => $company->id])
            ->assertOk()->assertJsonPath('example', true);
        $this->actingAs($admin)->postJson($this->siteUrl('/ar/admin/templates/preview'), ['locale' => 'ar', 'layout' => 'nope', 'company_id' => $company->id])->assertUnprocessable();
        $this->actingAs($this->superAdmin())->withSession([CurrentCompany::SESSION_KEY => null])
            ->postJson($this->siteUrl('/ar/admin/templates/preview'), ['locale' => 'ar', 'layout' => 'logo-side'])->assertOk();
    }

    /**
     * One click publishes what the preview shows: the screen goes with the request, it is saved as
     * the draft and published in one step, or nothing is.
     */
    public function test_publish_takes_what_is_on_the_screen(): void
    {
        $company = $this->makeCompany('Mazaya');
        $template = $this->makeTemplate($company);
        $company->update(['signature_template_id' => $template->id]);
        $this->makeAccount($this->makeDomain($company, 'mazayaco.ps'), 'info');
        $admin = $this->companyAdmin($company);
        $url = $this->siteUrl("/ar/admin/templates/{$template->id}/publish");

        // A wrong value: not saved, not published.
        $this->actingAs($admin)->post($url, $this->form(['settings' => ['primary_color' => 'red'], 'revision' => $template->fresh()->revision()]))->assertSessionHasErrors('settings.primary_color');
        $this->assertSame([TemplateStatus::DRAFT, 'Template'], [$template->fresh()->status, $template->fresh()->name]);

        $this->actingAs($admin)->post($url, $this->form(['layout' => 'logo-side', 'revision' => $template->fresh()->revision()]))->assertSessionHasNoErrors()->assertSessionHas('success');
        $published = $template->fresh();
        $this->assertSame(['Main', 'logo-side', 'logo-side'], [$published->name, $published->layout, $published->currentVersion->layout]);
        $this->assertFalse($published->hasUnpublishedChanges());
        $this->assertStringContainsString('#AABBCC', Signature::sole()->html);

        // Someone who may publish but not change: only what they were shown, and only while it is still so.
        $publisher = $this->staffWith($company, 'Signature Template View', 'Signature Template Publish');
        $seen = $this->form(['layout' => 'logo-side', 'name' => 'Another name', 'revision' => $template->fresh()->revision()]);
        $template->fresh()->update(['layout' => 'compact']);

        $this->actingAs($publisher)->post($url, $seen)->assertSessionHasErrors('revision');
        $this->assertSame(1, $template->fresh()->currentVersion->version);
        $this->actingAs($publisher)->post($url, [...$seen, 'layout' => 'compact', 'revision' => $template->fresh()->revision()])->assertSessionHas('success');
        $this->assertSame([2, 'compact', 'Main'], [$template->fresh()->currentVersion->version, $template->fresh()->currentVersion->layout, $template->fresh()->name]);
    }

    /**
     * Two people on one page: the second one's save or publish is refused, with the first one's work
     * untouched, until they have seen it.
     */
    public function test_an_old_page_does_not_overwrite_newer_work(): void
    {
        $company = $this->makeCompany('Mazaya');
        $template = $this->makeTemplate($company);
        $admin = $this->companyAdmin($company);
        $publisher = $this->staffWith($company, 'Signature Template View', 'Signature Template Publish');
        $url = $this->siteUrl("/en/admin/templates/{$template->id}");
        $opened = fn (): string => $this->actingAs($admin)->get("{$url}/edit")->assertOk()->viewData('page')['props']['template']['revision'];
        $message = 'This signature changed since you opened the page, so nothing was saved. See the newer one first.';

        $old = $opened();
        // Someone else saves meanwhile, in the same second.
        $this->actingAs($admin)->put($url, $this->form(['name' => 'Newer', 'revision' => $old]))->assertSessionHasNoErrors();

        $this->actingAs($admin)->put($url, $this->form(['name' => 'Older', 'layout' => 'compact', 'revision' => $old]))->assertSessionHasErrors(['revision' => $message]);
        $this->actingAs($admin)->post("{$url}/publish", $this->form(['name' => 'Older', 'layout' => 'compact', 'revision' => $old]))->assertSessionHasErrors(['revision' => $message]);
        $this->actingAs($publisher)->post("{$url}/publish", $this->form(['revision' => $old]))->assertSessionHasErrors(['revision' => $message]);
        $this->assertSame(['Newer', 'photo-side', TemplateStatus::DRAFT], [$template->fresh()->name, $template->fresh()->layout, $template->fresh()->status]);

        // A page that does not say what it was opened with is refused too.
        $this->actingAs($admin)->put($url, $this->form())->assertSessionHasErrors('revision');
        $this->actingAs($admin)->post("{$url}/publish")->assertSessionHasErrors('revision');

        // Publishing is newer work as well, and so is taking the template out of use.
        $seen = $opened();
        $this->actingAs($publisher)->post("{$url}/publish", $this->form(['revision' => $seen]))->assertSessionHas('success');
        $this->actingAs($admin)->put($url, $this->form(['revision' => $seen]))->assertSessionHasErrors('revision');
        $seen = $opened();
        $template->fresh()->archive();
        $this->actingAs($admin)->post("{$url}/publish", $this->form(['revision' => $seen]))->assertSessionHasErrors('revision');

        // With the newer one on the screen it goes on.
        $this->actingAs($admin)->post("{$url}/publish", $this->form(['layout' => 'compact', 'revision' => $opened()]))->assertSessionHas('success');
        $this->assertSame('compact', $template->fresh()->currentVersion->layout);
    }

    /**
     * What a company gets from a shared template is its published version: that is what it is shown
     * and what it copies, not the Super Admin's draft.
     */
    public function test_who_only_uses_a_template_sees_what_is_published(): void
    {
        $company = $this->makeCompany('Mazaya');
        $shared = $this->makeTemplate(null, 'Shared', ['layout' => 'compact']);
        $shared->publish($this->superAdmin());
        $shared->update(['layout' => 'logo-side', 'settings' => ['primary_color' => '#FF0000']]);
        $admin = $this->companyAdmin($company);
        $url = $this->siteUrl("/ar/admin/templates/{$shared->id}");

        $this->actingAs($admin)->get("{$url}/edit")->assertInertia(fn (Assert $page) => $page
            ->where('template.layout', 'compact')
            ->where('template.settings.primary_color', null)
            ->where('template.has_unpublished_changes', false)
            ->where('company.primary_color', '#1B2A5E'));
        $this->actingAs($admin)->post("{$url}/duplicate", ['company_id' => $company->id])->assertSessionHasNoErrors();
        $this->assertSame('compact', Template::withoutCompanyScope()->latest('id')->first()->layout);

        // Nothing of the draft in the list, in the labels or in a preview that asks for what is there.
        $this->actingAs($admin)->get("{$url}/edit")->assertInertia(fn (Assert $page) => $page->where('template.layout_label', __('Short, text only', [], 'ar')));
        $this->actingAs($admin)->get($this->siteUrl('/ar/admin/templates?filter[shared]=1'))->assertInertia(fn (Assert $page) => $page
            ->where('table.data.0.layout', 'compact')
            ->where('table.data.0.has_unpublished_changes', false));
        $this->assertStringNotContainsString('#FF0000', $this->actingAs($admin)->postJson("{$url}/preview", ['locale' => 'ar', 'company_id' => $company->id])->assertOk()->json('html'));

        // Who published it is not the companies' business; their own versions say it.
        $this->actingAs($admin)->get("{$url}/edit")->assertInertia(fn (Assert $page) => $page->has('versions', 1)->where('versions.0.published_by', null));

        $this->actingAs($this->superAdmin())->withSession([CurrentCompany::SESSION_KEY => null])->get("{$url}/edit")
            ->assertInertia(fn (Assert $page) => $page->where('template.layout', 'logo-side')->where('template.has_unpublished_changes', true)->where('versions.0.published_by', $this->superAdmin()->name));
    }

    /**
     * A shared template that was never published is there for a Super Admin only.
     */
    public function test_a_shared_draft_is_not_found_by_a_company(): void
    {
        $company = $this->makeCompany('Mazaya');
        $shared = $this->makeTemplate(null, 'Not ready');
        $admin = $this->companyAdmin($company);
        $url = $this->siteUrl("/ar/admin/templates/{$shared->id}");
        // A Super Admin gave it to the company before publishing it: its page does not lead to a 404.
        $company->update(['signature_template_id' => $shared->id]);

        $this->actingAs($admin)->get("{$url}/edit")->assertNotFound();
        $this->actingAs($admin)->post("{$url}/duplicate", ['company_id' => $company->id])->assertNotFound();
        $this->actingAs($admin)->postJson("{$url}/preview", ['locale' => 'ar'])->assertNotFound();
        $this->actingAs($admin)->put("{$url}/assignments", ['company_id' => $company->id, 'company' => true, 'departments' => [], 'domains' => [], 'employees' => []])->assertNotFound();
        $this->actingAs($admin)->get($this->siteUrl('/ar/admin/templates'))->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 0));
        $this->actingAs($admin)->get($this->siteUrl("/ar/admin/companies/{$company->id}/edit"))->assertInertia(fn (Assert $page) => $page->where('signature.template_id', null));

        // A Super Admin opens it, working in that company or in all of them.
        foreach ([null, $company->id] as $current) {
            $this->actingAs($this->superAdmin())->withSession([CurrentCompany::SESSION_KEY => $current])->get("{$url}/edit")->assertOk();
        }
    }

    /**
     * The company's page says where its signature stands, whatever company the admin works in.
     */
    public function test_company_page_leads_to_its_signature(): void
    {
        $company = $this->makeCompany('Mazaya');
        $other = $this->makeCompany('Other');
        $this->makeAccount($this->makeDomain($company, 'mazayaco.ps'), 'info');
        $super = $this->superAdmin();
        $signature = fn (array $expected) => $this->actingAs($super)
            ->withSession([CurrentCompany::SESSION_KEY => $other->id])
            ->get($this->siteUrl("/ar/admin/companies/{$company->id}/edit"))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('signature', $expected));

        $signature(['template_id' => null, 'is_published' => false, 'accounts_count' => 0]);

        $template = $this->makeTemplate($company);
        $company->update(['signature_template_id' => $template->id]);
        $signature(['template_id' => $template->id, 'is_published' => false, 'accounts_count' => 0]);

        $template->publish($super);
        $signature(['template_id' => $template->id, 'is_published' => true, 'accounts_count' => 1]);

        // Nothing about signatures for someone who has no business with them.
        $this->actingAs($this->staffWith($company, 'Company Update'))->get($this->siteUrl("/ar/admin/companies/{$company->id}/edit"))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('signature', null));
    }

    public function test_deleted_template_is_listed_on_request_and_restored(): void
    {
        $company = $this->makeCompany('Mazaya');
        $template = $this->makeTemplate($company);
        $template->delete();
        $admin = $this->companyAdmin($company);

        $this->actingAs($admin)->get($this->siteUrl('/ar/admin/templates?filter[deleted]=1'))
            ->assertInertia(fn (Assert $page) => $page->where('table.data.0.id', $template->id)->where('table.data.0.can_restore', true)->where('table.data.0.can_update', false));
        $this->actingAs($admin)->put($this->siteUrl("/ar/admin/templates/{$template->id}/restore"))->assertSessionHas('success');
        $this->assertNotSoftDeleted($template);
    }

    /**
     * Someone of the company's staff who holds these permissions and no others.
     */
    private function staffWith(Company $company, string ...$permissions): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::create(['name' => implode(', ', $permissions), 'guard_name' => 'web'])->givePermissionTo($permissions));
        $user->companies()->attach($company->id);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function form(array $values = []): array
    {
        return [
            'name' => 'Main',
            'layout' => 'photo-side',
            'is_locked' => false,
            'shared' => false,
            'settings' => [...SignatureSettings::normalize([]), 'primary_color' => '#aabbcc'],
            ...$values,
        ];
    }
}
