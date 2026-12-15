<?php

namespace Tests\Feature\Signature;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Modules\Company\Entities\Company;
use Modules\Company\Enums\CompanyStatus;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Enums\EmployeeStatus;
use Modules\Employee\Enums\SocialPlatform;
use Modules\Employee\Services\EmployeeCsvService;
use Modules\Mail\Entities\Account;
use Modules\Mail\Enums\AccountStatus;
use Modules\Mail\Enums\AccountType;
use Modules\Signature\Entities\Signature;
use Modules\Signature\Entities\Template;
use Modules\Signature\Enums\TemplateStatus;
use Modules\Signature\Jobs\RenderSignatures;
use Modules\Signature\Services\SignatureRenderer;
use Modules\Signature\Support\SignatureData;
use Modules\Signature\Support\SignatureSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\MakesSignatures;
use Tests\DatabaseTestCase;

/**
 * From a template to the stored signature of each account: only what is published counts, the most
 * specific template wins, every change reaches the accounts it touches, once, and an account that
 * should have no signature keeps none.
 */
class SignaturePublishingTest extends DatabaseTestCase
{
    use MakesSignatures;

    private Company $company;

    private Employee $employee;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        Storage::fake('media-private');

        $this->company = $this->makeCompany('Mazaya');
        $this->employee = $this->makeEmployee($this->company, 'Shadi', 'Maraqa', ['department_id' => $this->makeDepartment($this->company, 'Sales')->id]);
        $this->account = $this->makeAccount($this->makeDomain($this->company, 'mazayaco.ps'), 'shadi', ['employee_id' => $this->employee->id]);
    }

    public function test_draft_changes_do_not_reach_signatures(): void
    {
        $template = $this->companyTemplate();
        $html = $this->html();
        $this->assertStringContainsString('#1B2A5E', $html);

        $template->update(['layout' => 'compact', 'settings' => ['primary_color' => '#FF0000'], 'name' => 'New name']);
        // Something else makes the signature be drawn again: still from the published version.
        $this->employee->update(['mobile_phone' => '0599 000 111']);

        $this->assertStringContainsString('0599 000 111', $this->html());
        $this->assertStringNotContainsString('#FF0000', $this->html());
        $this->assertTrue($this->find($template)->hasUnpublishedChanges());

        $this->find($template)->publish($this->superAdmin());
        $this->assertStringContainsString('#FF0000', $this->html());
        $this->assertFalse($this->find($template)->hasUnpublishedChanges());
    }

    public function test_publish_renders_every_account_of_the_company(): void
    {
        $second = $this->makeAccount($this->account->domain()->withoutGlobalScopes()->first(), 'info');
        $foreign = $this->makeAccount($this->makeDomain($this->makeCompany('Other'), 'other.ps'), 'info');
        $template = $this->makeTemplate($this->company);
        $this->company->update(['signature_template_id' => $template->id]);

        // Given to the company while still a draft: nothing yet.
        $this->assertSame(0, Signature::count());
        $this->assertNull($this->account->signatureTemplate());

        $version = $template->publish($this->superAdmin());

        $this->assertSame(1, $version->version);
        $this->assertSame(TemplateStatus::PUBLISHED, $template->status);
        $this->assertEqualsCanonicalizing([$this->account->id, $second->id], Signature::pluck('account_id')->all());

        $signature = Signature::where('account_id', $this->account->id)->sole();
        $this->assertSame('ar', $signature->locale);
        $this->assertSame($version->id, $signature->template_version_id);
        $this->assertSame(hash('sha256', $signature->html), $signature->hash);
        $this->assertNotNull($signature->rendered_at);
        $this->assertStringContainsString('Shadi Maraqa', $signature->html);

        // A shared template reaches the accounts of every company that uses it.
        $shared = $this->makeTemplate(null, 'Shared');
        Company::withoutGlobalScopes()->findOrFail($foreign->company_id)->update(['signature_template_id' => $shared->id]);
        $shared->publish($this->superAdmin());
        $this->assertSame($shared->current_version_id, Signature::where('account_id', $foreign->id)->sole()->template_version_id);

        $this->assertSame(['version' => 1], Activity::query()->where('event', 'published')->where('subject_id', $template->id)->sole()->attribute_changes['attributes']);
    }

    public function test_rollback_publishes_a_copy(): void
    {
        $template = $this->companyTemplate(['primary_color' => '#111111']);
        $first = $template->currentVersion;
        $template->update(['layout' => 'compact', 'settings' => ['primary_color' => '#222222']]);
        $template->publish($this->superAdmin());
        $this->assertStringContainsString('#222222', $this->html());

        $third = $template->rollback($first, $this->superAdmin());

        $this->assertSame([3, 2, 1], $template->versions()->pluck('version')->all());
        $this->assertSame('photo-side', $third->layout);
        $this->assertSame($third->id, $template->current_version_id);
        $this->assertStringContainsString('#111111', $this->html());
        // The page shows what is live: the draft goes back too.
        $this->assertFalse($template->hasUnpublishedChanges());
        $this->assertSame('#111111', SignatureSettings::normalize($template->settings)['primary_color']);
        $this->assertTrue(Activity::query()->where('event', 'rolled-back')->where('subject_id', $template->id)->exists());

        // A version never changes, and another template's is not taken.
        try {
            $first->update(['layout' => 'compact']);
            $this->fail('A version must not change.');
        } catch (LogicException) {
            $this->assertSame('photo-side', $first->fresh()->layout);
        }

        $this->expectException(LogicException::class);
        $template->rollback($this->published($this->makeTemplate($this->company))->currentVersion, $this->superAdmin());
    }

    /**
     * @param  list<string>  $levels  where a template is given
     */
    #[DataProvider('assignments')]
    public function test_most_specific_template_wins(array $levels, ?string $expected, ?string $unusable = null): void
    {
        $records = [
            'company' => $this->company,
            'domain' => $this->account->domain()->withoutGlobalScopes()->first(),
            'department' => $this->employee->department()->withoutGlobalScopes()->first(),
            'employee' => $this->employee,
        ];

        foreach ($levels as $level) {
            $template = $this->published($this->makeTemplate($this->company, $level));
            $records[$level]->update(['signature_template_id' => $template->id]);

            if ($level === $unusable) {
                $template->archive();
            }
        }

        $template = $this->account->signatureTemplate();

        $this->assertSame($expected, $template?->name);
        $this->assertSame($expected === null ? [] : [$template->current_version_id], Signature::where('account_id', $this->account->id)->pluck('template_version_id')->all());
    }

    /**
     * @return iterable<string, array{0: list<string>, 1: ?string, 2?: string}>
     */
    public static function assignments(): iterable
    {
        yield 'none' => [[], null];
        yield 'company' => [['company'], 'company'];
        yield 'domain before company' => [['company', 'domain'], 'domain'];
        yield 'department before domain' => [['company', 'domain', 'department'], 'department'];
        yield 'employee before all' => [['company', 'domain', 'department', 'employee'], 'employee'];
        yield 'employee before company' => [['employee', 'company'], 'employee'];
        yield 'an archived one gives way' => [['company', 'employee'], 'company', 'employee'];
        yield 'only an archived one' => [['domain'], null, 'domain'];
    }

    public function test_employee_change_rerenders(): void
    {
        $this->companyTemplate(['slogan' => ['ar' => 'شعار']]);
        $changes = [
            'phone' => [fn () => $this->employee->update(['work_phone' => '02 111 2222']), '02 111 2222'],
            'name' => [function (): void {
                $this->employee->translateOrNew('ar')->first_name = 'شادي';
                $this->employee->save();
            }, 'شادي'],
            'link' => [fn () => $this->employee->replaceSocialLinks([['platform' => SocialPlatform::LINKEDIN->value, 'url' => 'https://linkedin.com/in/shadi']]), 'linkedin.com/in/shadi'],
            'photo' => [fn () => $this->employee->addPhoto(UploadedFile::fake()->image('me.png', 400, 400)), '/media/signature/photo/'],
            'department' => [function (): void {
                $department = $this->employee->department()->withoutGlobalScopes()->first();
                $department->translateOrNew('ar')->name = 'المبيعات';
                $department->save();
            }, 'المبيعات'],
            'company' => [fn () => $this->company->update(['secondary_color' => '#00AA00']), '#00AA00'],
            'company address' => [function (): void {
                $this->company->translateOrNew('ar')->address = 'الخليل';
                $this->company->save();
            }, 'الخليل'],
            'logo' => [fn () => $this->company->addLogo(UploadedFile::fake()->image('logo.png', 300, 100)), '/media/signature/logo/'],
        ];

        foreach ($changes as $what => [$change, $text]) {
            $this->assertStringNotContainsString($text, $this->html(), $what);
            $change();
            $this->assertStringContainsString($text, $this->html(), $what);
        }

        // And what is taken away goes.
        $this->employee->replaceSocialLinks([]);
        $this->employee->unsetRelations();
        $this->company->unsetRelations();
        $this->employee->clearMediaCollection('photo');
        $this->company->clearMediaCollection('logo');
        $this->assertStringNotContainsString('linkedin.com', $this->html());
        $this->assertStringNotContainsString('<img', $this->html());

        // The account gets another employee, or none.
        $this->account->update(['employee_id' => null]);
        $this->assertStringNotContainsString('شادي', $this->html());
        $this->assertStringContainsString('Mazaya', $this->html());
    }

    /**
     * One save of an employee writes many rows: each account is still drawn once, and an import
     * draws only the employees it changed.
     */
    public function test_each_account_is_drawn_once_however_much_is_saved(): void
    {
        $this->companyTemplate();
        $other = $this->makeEmployee($this->company, 'Ali', 'Test', ['employee_number' => 'E-2']);
        $this->makeAccount($this->account->domain()->withoutGlobalScopes()->first(), 'ali', ['employee_id' => $other->id]);
        $this->employee->update(['employee_number' => 'E-1']);
        $admin = $this->companyAdmin($this->company);
        $drawn = $this->countRenders();

        $form = [
            'department_id' => $this->employee->department_id,
            'employee_number' => 'E-1',
            'work_phone' => '02 111 2222',
            'status' => EmployeeStatus::ACTIVE->value,
            'translations' => ['ar' => ['first_name' => 'شادي', 'last_name' => 'مرقة'], 'en' => ['first_name' => 'Shadi', 'last_name' => 'M']],
            'social_links' => [['platform' => 1, 'url' => 'https://linkedin.com/in/a'], ['platform' => 2, 'url' => 'https://x.com/a']],
            'photo' => UploadedFile::fake()->image('me.png', 400, 400),
        ];
        $this->actingAs($admin)->put($this->siteUrl("/ar/admin/employees/{$this->employee->id}"), $form)->assertSessionHasNoErrors();
        $this->assertSame(1, $drawn->count);
        $this->assertStringContainsString('02 111 2222', $this->html());

        $drawn->count = 0;
        $row = fn (string $number, string $name, string $phone) => "{$number},{$name},ب,A,B,,,,{$phone},,,\n";
        $csv = UploadedFile::fake()->createWithContent('employees.csv', implode(',', EmployeeCsvService::COLUMNS)."\n".$row('E-1', 'أحمد', '022222222').$row('E-2', 'علي', '023333333').$row('E-3', 'جديد', '024444444'));
        $this->actingAs($admin)->post($this->siteUrl('/ar/admin/employees/import'), ['file' => $csv, 'company_id' => $this->company->id])->assertSessionHasNoErrors();
        $this->assertSame(2, $drawn->count);

        // The same file again changes nothing, so nothing is drawn.
        $this->actingAs($admin)->post($this->siteUrl('/ar/admin/employees/import'), ['file' => $csv, 'company_id' => $this->company->id])->assertSessionHasNoErrors();
        $this->assertSame(2, $drawn->count);

        $drawn->count = 0;
        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/employees/bulk'), ['action' => 'deactivate', 'ids' => [$this->employee->id, $other->id], 'company_id' => $this->company->id])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, Signature::count());
        $this->assertSame(0, $drawn->count);
    }

    /**
     * What is undone was never there; and a signature that cannot be drawn does not stop a save.
     */
    public function test_rendering_waits_for_the_save_and_never_breaks_it(): void
    {
        $this->companyTemplate();
        $html = $this->html();
        $drawn = $this->countRenders();

        try {
            DB::transaction(function (): void {
                $this->employee->update(['work_phone' => '02 999 9999']);
                throw new RuntimeException('undone');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(0, $drawn->count);
        $this->assertSame($html, $this->html());

        $this->app->bind(SignatureRenderer::class, fn () => throw new RuntimeException('cannot draw'));
        $this->assertTrue($this->employee->refresh()->update(['work_phone' => '02 888 8888']));
        $this->assertSame($html, $this->html());

        $this->app->bind(SignatureRenderer::class);
        $this->artisan('signatures:render', ['--company' => $this->company->id])->assertSuccessful();
        $this->assertStringContainsString('02 888 8888', $this->html());
    }

    /**
     * Every night what is stored is made what it should be: a missing signature is drawn, and one
     * that should not be there goes.
     */
    public function test_signatures_are_repaired_every_night(): void
    {
        $this->companyTemplate();
        $row = (array) DB::table((new Signature)->getTable())->first(['template_version_id', 'html', 'hash']);
        $suspended = $this->makeAccount($this->account->domain()->withoutGlobalScopes()->first(), 'old', ['status' => AccountStatus::SUSPENDED]);
        $deleted = $this->makeAccount($this->account->domain()->withoutGlobalScopes()->first(), 'gone');
        $deleted->delete();

        // As a change that never reached the signatures leaves them.
        DB::table((new Signature)->getTable())->delete();
        foreach ([[$suspended->id, 'ar'], [$deleted->id, 'ar'], [$this->account->id, 'en']] as [$id, $locale]) {
            DB::table((new Signature)->getTable())->insert([...$row, 'account_id' => $id, 'locale' => $locale]);
        }

        $event = collect(app(Schedule::class)->events())->first(fn (Event $event) => str_contains((string) $event->command, 'signatures:render'));
        $this->assertNotNull($event, 'signatures:render is not scheduled.');
        $this->assertSame('0 4 * * *', $event->expression);

        $this->artisan('signatures:render')->assertSuccessful();
        $this->assertSame([[$this->account->id, 'ar']], Signature::all()->map(fn (Signature $signature) => [$signature->account_id, $signature->locale])->all());
    }

    public function test_both_languages_give_two_signatures(): void
    {
        $this->companyTemplate();
        $this->assertSame(['ar'], Signature::pluck('locale')->all());

        $this->account->update(['signature_locales' => ['ar', 'en'], 'default_signature_locale' => 'en']);

        $signatures = Signature::where('account_id', $this->account->id)->orderBy('locale')->get();
        $this->assertSame(['ar', 'en'], $signatures->pluck('locale')->all());
        $this->assertStringContainsString('dir="rtl"', $signatures[0]->html);
        $this->assertStringNotContainsString('dir="rtl"', $signatures[1]->html);

        $this->account->update(['signature_locales' => ['en']]);
        $this->assertSame(['en'], Signature::pluck('locale')->all());

        // Nothing usable chosen: the default language.
        $this->account->update(['signature_locales' => ['xx']]);
        $this->assertSame(['en'], Signature::pluck('locale')->all());
    }

    /**
     * info@ speaks for the company whoever is responsible for it: none of that employee's details,
     * none of the templates given to them or their department, and it stays when they leave.
     */
    public function test_a_shared_mailbox_speaks_for_the_company(): void
    {
        $this->company->update(['phone' => '02 555 5555', 'website' => 'https://mazayaco.ps']);
        $this->employee->update(['work_phone' => '02 111 2222', 'mobile_phone' => '0599 000 111']);
        $this->employee->addPhoto(UploadedFile::fake()->image('me.png', 400, 400));
        $domain = $this->account->domain()->withoutGlobalScopes()->first();
        $department = $this->employee->department()->withoutGlobalScopes()->first();
        $templates = collect(['company', 'domain', 'department', 'employee'])->mapWithKeys(fn (string $level) => [$level => $this->published($this->makeTemplate($this->company, $level))]);
        $this->company->update(['signature_template_id' => $templates['company']->id]);
        $department->update(['signature_template_id' => $templates['department']->id]);
        $this->assertStringContainsString('Shadi Maraqa', $this->html());

        // Changing the type draws it again, at once.
        $this->account->update(['type' => AccountType::SHARED]);

        foreach (['Mazaya', '02 555 5555', 'https://mazayaco.ps', 'shadi@mazayaco.ps'] as $text) {
            $this->assertStringContainsString($text, $this->html());
        }

        foreach (['Shadi', '02 111 2222', '0599 000 111', '/media/signature/photo/', 'Sales'] as $text) {
            $this->assertStringNotContainsString($text, $this->html());
        }

        $this->assertSame('company', $this->account->signatureTemplate()?->name);
        $this->employee->update(['signature_template_id' => $templates['employee']->id]);
        $this->assertSame('company', $this->account->signatureTemplate()?->name);
        $domain->update(['signature_template_id' => $templates['domain']->id]);
        $this->assertSame('domain', $this->account->signatureTemplate()?->name);

        // Publishing says the same number.
        $signed = fn (string $level) => $templates[$level]->signedAccounts(Account::withoutCompanyScope())->count();
        $this->assertSame([1, 0, 0], [$signed('domain'), $signed('department'), $signed('employee')]);

        // Whoever is responsible for it may be away, leave or be deleted.
        $this->employee->update(['status' => EmployeeStatus::LEFT]);
        $this->assertStringContainsString('Mazaya', $this->html());
        $this->assertSame(1, $signed('domain'));
        $this->employee->delete();
        $this->assertStringContainsString('Mazaya', $this->html());
        $this->assertSame(1, $signed('domain'));

        // A personal one of the same employee goes, as before; an alias too.
        foreach ([AccountType::PERSONAL, AccountType::ALIAS] as $type) {
            $this->account->update(['type' => $type]);
            $this->assertSame('', $this->html());
        }

        $this->employee->restore();
        $this->employee->update(['status' => EmployeeStatus::ACTIVE]);
        $this->assertStringContainsString('Shadi Maraqa', $this->html());
        $this->assertSame('employee', $this->account->signatureTemplate()?->name);
    }

    /**
     * Roundcube reads the stored rows: an account that should not write in the company's name has none.
     */
    #[DataProvider('reasonsForNone')]
    public function test_an_account_that_should_have_no_signature_loses_it(string $reason): void
    {
        $this->companyTemplate();
        $this->assertSame(1, Signature::count());

        [$stop, $resume] = [
            'company suspended' => [fn () => $this->company->update(['status' => CompanyStatus::INACTIVE]), fn () => $this->company->update(['status' => CompanyStatus::ACTIVE])],
            'company archived' => [fn () => $this->company->update(['status' => CompanyStatus::ARCHIVED]), fn () => $this->company->update(['status' => CompanyStatus::ACTIVE])],
            'company deleted' => [fn () => $this->company->delete(), fn () => $this->company->restore()],
            'employee left' => [fn () => $this->employee->update(['status' => EmployeeStatus::LEFT]), fn () => $this->employee->update(['status' => EmployeeStatus::ACTIVE])],
            'employee inactive' => [fn () => $this->employee->update(['status' => EmployeeStatus::INACTIVE]), fn () => $this->employee->update(['status' => EmployeeStatus::ACTIVE])],
            'employee deleted' => [fn () => $this->employee->delete(), fn () => $this->employee->restore()],
            'account suspended' => [fn () => $this->account->update(['status' => AccountStatus::SUSPENDED]), fn () => $this->account->update(['status' => AccountStatus::ACTIVE])],
            'account deleted on the server' => [fn () => $this->account->update(['status' => AccountStatus::DELETED_ON_SERVER]), fn () => $this->account->update(['status' => AccountStatus::ACTIVE])],
            'account deleted' => [fn () => $this->account->delete(), fn () => $this->account->restore()],
        ][$reason];

        $stop();
        $this->assertSame(0, Signature::count(), $reason);

        // Nothing brings it back while that lasts.
        RenderSignatures::dispatchSync($this->account->id);
        $this->assertSame(0, Signature::count(), $reason);

        $resume();
        $this->assertSame(1, Signature::count(), $reason);
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function reasonsForNone(): iterable
    {
        foreach (['company suspended', 'company archived', 'company deleted', 'employee left', 'employee inactive', 'employee deleted', 'account suspended', 'account deleted on the server', 'account deleted'] as $reason) {
            yield $reason => [$reason];
        }
    }

    public function test_foreign_template_cannot_be_assigned_or_previewed(): void
    {
        $foreign = $this->makeCompany('Other');
        $foreignTemplate = $this->published($this->makeTemplate($foreign, 'Secret name'));
        $foreignEmployee = $this->makeEmployee($foreign, 'Stranger');
        $foreignDepartment = $this->makeDepartment($foreign, 'Secret department');
        $template = $this->published($this->makeTemplate($this->company, 'Own'));
        $shared = $this->published($this->makeTemplate(null, 'Shared'));
        $admin = $this->companyAdmin($this->company);
        $url = fn (Template $template, string $action) => $this->siteUrl("/ar/admin/templates/{$template->id}/{$action}");
        $targets = ['company' => true, 'departments' => [], 'domains' => [], 'employees' => []];

        $this->actingAs($admin)->put($url($foreignTemplate, 'assignments'), ['company_id' => $this->company->id, ...$targets])->assertNotFound();
        $this->actingAs($admin)->postJson($url($foreignTemplate, 'preview'), ['locale' => 'ar'])->assertNotFound();

        foreach ([$template, $shared] as $own) {
            $response = $this->actingAs($admin)
                ->put($url($own, 'assignments'), ['company_id' => $this->company->id, ...$targets, 'departments' => [$foreignDepartment->id], 'employees' => [$foreignEmployee->id]])
                ->assertSessionHasErrors(['departments.0', 'employees.0']);
            $this->assertStringNotContainsString('Secret', json_encode(session('errors')->all()));

            $this->actingAs($admin)
                ->postJson($url($own, 'preview'), ['locale' => 'ar', 'company_id' => $this->company->id, 'employee_id' => $foreignEmployee->id])
                ->assertUnprocessable()->assertJsonValidationErrors('employee_id');
        }

        $this->actingAs($admin)->postJson($url($shared, 'preview'), ['locale' => 'ar', 'company_id' => $foreign->id])->assertUnprocessable()->assertJsonValidationErrors('company_id');
        $this->assertNull($this->company->fresh()->signature_template_id);

        // Code that skips the form is stopped by the records themselves.
        foreach ([$this->company, $this->employee, $this->account->domain()->withoutGlobalScopes()->first()] as $record) {
            try {
                $record->update(['signature_template_id' => $foreignTemplate->id]);
                $this->fail('A foreign template must be refused.');
            } catch (\Illuminate\Validation\ValidationException $exception) {
                $this->assertStringNotContainsString('Secret', $exception->getMessage());
            }
        }

        // Even written by hand, it is not used.
        DB::table($this->company->getTable())->where('id', $this->company->id)->update(['signature_template_id' => $foreignTemplate->id]);
        $this->assertNull($this->account->signatureTemplate());

        // The shared one is everyone's to use.
        $this->actingAs($admin)->put($url($shared, 'assignments'), ['company_id' => $this->company->id, ...$targets])->assertSessionHasNoErrors();
        $this->assertSame('Shared', $this->account->signatureTemplate()?->name);
    }

    public function test_template_in_use_cannot_be_deleted(): void
    {
        $template = $this->companyTemplate();
        $admin = $this->companyAdmin($this->company);
        $delete = fn () => $this->actingAs($admin)->delete($this->siteUrl("/ar/admin/templates/{$template->id}"));

        foreach ([$this->company, $this->employee, $this->employee->department()->withoutGlobalScopes()->first(), $this->account->domain()->withoutGlobalScopes()->first()] as $record) {
            $this->company->update(['signature_template_id' => null]);
            $record->update(['signature_template_id' => $template->id]);

            $delete()->assertSessionHas('error', __('This template is in use. Take it off first, or archive it.', [], 'ar'));
            $this->assertNotSoftDeleted($template);
            $record->update(['signature_template_id' => null]);
        }

        // Archiving is allowed in use: the signatures go, the assignment stays.
        $this->company->update(['signature_template_id' => $template->id]);
        $this->assertSame(1, Signature::count());
        $this->actingAs($admin)->put($this->siteUrl("/ar/admin/templates/{$template->id}/archive"))->assertSessionHas('success');
        $this->assertSame(0, Signature::count());
        $this->assertSame($template->id, $this->company->fresh()->signature_template_id);

        $this->company->update(['signature_template_id' => null]);
        $delete()->assertSessionHas('success');
        $this->assertSoftDeleted($template);
    }

    /**
     * Counts the signatures drawn from now on.
     */
    private function countRenders(): object
    {
        $counter = new class extends SignatureRenderer
        {
            public int $count = 0;

            public function render(string $layout, SignatureSettings $settings, SignatureData $data, string $locale): string
            {
                $this->count++;

                return parent::render($layout, $settings, $data, $locale);
            }
        };
        $this->app->instance(SignatureRenderer::class, $counter);

        return $counter;
    }

    /**
     * A published template given to the company.
     *
     * @param  array<string, mixed>  $settings
     */
    private function companyTemplate(array $settings = []): Template
    {
        $template = $this->published($this->makeTemplate($this->company, 'Company', ['settings' => $settings]));
        $this->company->update(['signature_template_id' => $template->id]);

        return $template;
    }

    private function published(Template $template): Template
    {
        $template->publish($this->superAdmin());

        return $template;
    }

    private function find(Template $template): Template
    {
        return Template::withoutCompanyScope()->findOrFail($template->id);
    }

    private function html(): string
    {
        return (string) Signature::where('account_id', $this->account->id)->value('html');
    }
}
