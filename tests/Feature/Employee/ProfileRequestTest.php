<?php

namespace Tests\Feature\Employee;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Support\CurrentCompany;
use Modules\Employee\database\seeders\PermissionSeeder;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Entities\ProfileRequest;
use Modules\Employee\Enums\ProfileRequestStatus;
use Modules\Employee\Enums\SocialPlatform;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesEmployees;
use Tests\DatabaseTestCase;

/**
 * An employee changes their phones, extension, links and photo at /me. The company decides whether
 * a change waits for a reviewer (ProfileRequest) or is applied at once; nothing else is theirs.
 */
class ProfileRequestTest extends DatabaseTestCase
{
    use MakesEmployees;

    private const PERMISSION = 'Employee Profile Request Review';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media-private');
    }

    public function test_request_waits_for_approval(): void
    {
        $company = $this->makeCompany('Mazaya');
        [$employee, $user] = $this->linkedEmployee($company, 'Shadi', ['mobile_phone' => '+970 599 000 001', 'extension' => '100']);

        // The same rules as the admin's form.
        $this->actingAs($user)
            ->put($this->siteUrl('/ar/me'), $this->payload([
                'mobile_phone' => 'call me',
                'extension' => '12a',
                'social_links' => [['platform' => SocialPlatform::LINKEDIN->value, 'url' => 'http://linkedin.com/in/shadi']],
                'photo' => UploadedFile::fake()->image('small.png', 120, 120),
            ]))
            ->assertSessionHasErrors(['mobile_phone', 'extension', 'social_links.0.url', 'photo']);
        $this->assertSame(0, $this->requestsOf($employee)->count());

        $this->actingAs($user)
            ->from($this->siteUrl('/ar/me'))
            ->put($this->siteUrl('/ar/me'), $this->payload([
                'extension' => '100',
                'photo' => UploadedFile::fake()->image('me.png', 900, 600),
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success')
            ->assertRedirect($this->siteUrl('/ar/me'));

        $request = $this->requestsOf($employee)->sole();
        $this->assertSame(ProfileRequestStatus::PENDING, $request->status);
        $this->assertSame($company->id, $request->company_id);
        $this->assertNull($request->reviewed_by);
        $this->assertNull($request->reviewed_at);

        // Only what differs is asked for: the extension stayed as it was.
        $changes = $request->getAttribute('changes');
        $this->assertEqualsCanonicalizing(['work_phone', 'mobile_phone', 'social_links', 'photo'], array_keys($changes));
        $this->assertSame('+970 599 000 001', $changes['mobile_phone']['old']);
        $this->assertSame('+970 599 123 456', $changes['mobile_phone']['new']);
        $this->assertEquals([['platform' => SocialPlatform::LINKEDIN->value, 'url' => 'https://www.linkedin.com/in/shadi']], $changes['social_links']['new']);

        // The employee's record does not move until the review.
        $employee = $employee->fresh();
        $this->assertSame('+970 599 000 001', $employee->mobile_phone);
        $this->assertNull($employee->work_phone);
        $this->assertCount(0, $employee->socialLinks);
        $this->assertNull($employee->getFirstMedia('photo'));

        // The employee sees that it waits, with what they asked for in the form.
        $this->actingAs($user)
            ->get($this->siteUrl('/en/me'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employee/Me/Index')
                ->where('employee.mobile_phone', '+970 599 000 001')
                ->where('approvalRequired', true)
                ->where('lastRequest.status', ProfileRequestStatus::PENDING->value)
                ->missing('lastRequest.id')
                ->where('form.mobile_phone', '+970 599 123 456')
                ->where('form.extension', '100')
                ->has('form.social_links', 1)
                ->has('proposedPhoto', 1));
    }

    public function test_approval_applies_fields_links_and_photo(): void
    {
        $company = $this->makeCompany('Mazaya');
        [$employee, $user] = $this->linkedEmployee($company, 'Shadi', ['mobile_phone' => '+970 599 000 001', 'extension' => '100']);
        $employee->socialLinks()->create(['platform' => SocialPlatform::X, 'url' => 'https://x.com/old', 'sort_order' => 0]);
        $request = $this->submit($user, $employee, ['extension' => '100', 'photo' => UploadedFile::fake()->image('me.png', 900, 600)]);
        $admin = $this->companyAdmin($company);

        // Someone else changes the extension meanwhile: it was not asked for, so it stays.
        $employee->fresh()->update(['extension' => '222']);

        // The reviewer sees old → new and the photo through a signed link.
        $photoUrl = $request->photoUrl();
        $this->actingAs($admin)
            ->get($this->siteUrl('/en/admin/profile-requests'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employee/ProfileRequest/Index')
                ->where('table.meta.total', 1)
                ->where('table.data.0.id', $request->id)
                ->where('table.data.0.employee', 'Shadi Test')
                ->where('table.data.0.can_review', true)
                ->where('table.data.0.changes', function ($changes) {
                    $mobile = collect($changes)->firstWhere('field', 'mobile_phone');
                    $links = collect($changes)->firstWhere('field', 'social_links');

                    return $mobile['old'][0]['text'] === '+970 599 000 001'
                        && $mobile['new'][0]['text'] === '+970 599 123 456'
                        && $links['old'][0]['text'] === 'https://x.com/old'
                        && $links['new'][0]['text'] === 'https://www.linkedin.com/in/shadi';
                })
                ->where('table.data.0.photo.new', fn ($url) => is_string($url) && str_contains($url, 'signature=')));
        $this->get($photoUrl)->assertOk();

        $this->actingAs($admin)
            ->post($this->siteUrl("/ar/admin/profile-requests/{$request->id}/approve"))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $employee = $employee->fresh();
        $this->assertSame('+970 599 123 456', $employee->mobile_phone);
        $this->assertSame('02 222 3333', $employee->work_phone);
        $this->assertSame('222', $employee->extension);
        $this->assertSame(['https://www.linkedin.com/in/shadi'], $employee->socialLinks->pluck('url')->all());
        $this->assertNotNull($employee->getFirstMedia('photo'));
        $this->assertFileExists($employee->getFirstMedia('photo')->getPath('avatar'));
        $this->get($employee->photoUrl('avatar'))->assertOk();

        // The photo moved: the request keeps none, and its old link opens nothing.
        $request = $request->fresh();
        $this->assertSame(ProfileRequestStatus::APPROVED, $request->status);
        $this->assertSame($admin->id, $request->reviewed_by);
        $this->assertNotNull($request->reviewed_at);
        $this->assertNull($request->getFirstMedia('photo'));
        $this->get($photoUrl)->assertNotFound();

        // Audited: who reviewed, and what changed on the employee.
        $this->assertTrue($this->audit($request)->where('event', 'updated')->where('causer_id', $admin->id)->exists());
        $this->assertTrue($this->audit($employee)->where('causer_id', $admin->id)->get()
            ->contains(fn (Activity $entry) => ($entry->attribute_changes['attributes']['mobile_phone'] ?? null) === '+970 599 123 456'));
        $this->assertTrue($this->audit($employee)->where('causer_id', $admin->id)->get()
            ->contains(fn (Activity $entry) => isset($entry->attribute_changes['attributes']['social_links'], $entry->attribute_changes['attributes']['photo'])));
    }

    public function test_rejection_changes_nothing_and_shows_the_note(): void
    {
        $company = $this->makeCompany('Mazaya');
        [$employee, $user] = $this->linkedEmployee($company, 'Shadi', ['mobile_phone' => '+970 599 000 001']);
        $request = $this->submit($user, $employee, ['photo' => UploadedFile::fake()->image('me.png', 900, 600)]);
        $admin = $this->companyAdmin($company);

        $this->actingAs($admin)
            ->post($this->siteUrl("/ar/admin/profile-requests/{$request->id}/reject"), ['note' => str_repeat('x', 1001)])
            ->assertSessionHasErrors('note');
        $this->actingAs($admin)
            ->post($this->siteUrl("/ar/admin/profile-requests/{$request->id}/reject"), ['note' => 'Use a work photo.'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $request = $request->fresh();
        $this->assertSame(ProfileRequestStatus::REJECTED, $request->status);
        $this->assertSame('Use a work photo.', $request->review_note);
        $this->assertSame($admin->id, $request->reviewed_by);

        $employee = $employee->fresh();
        $this->assertSame('+970 599 000 001', $employee->mobile_phone);
        $this->assertCount(0, $employee->socialLinks);
        $this->assertNull($employee->getFirstMedia('photo'));

        $this->actingAs($user)
            ->get($this->siteUrl('/en/me'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('lastRequest.status', ProfileRequestStatus::REJECTED->value)
                ->where('lastRequest.review_note', 'Use a work photo.')
                ->where('form.mobile_phone', '+970 599 000 001')
                ->has('proposedPhoto', 0));
    }

    public function test_applies_at_once_when_approval_is_off(): void
    {
        $company = $this->makeCompany('Mazaya');
        [$employee, $user] = $this->linkedEmployee($company, 'Shadi', ['mobile_phone' => '+970 599 000 001']);

        // A request still waiting when the setting goes off is replaced too.
        $this->submit($user, $employee, ['photo' => UploadedFile::fake()->image('me.png', 900, 600)]);
        $company->update(['profile_approval_required' => false]);

        $this->actingAs($user->fresh())
            ->put($this->siteUrl('/ar/me'), $this->payload(['mobile_phone' => '+970 599 777 777']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame(0, $this->requestsOf($employee)->count());
        $employee = $employee->fresh();
        $this->assertSame('+970 599 777 777', $employee->mobile_phone);
        $this->assertSame('1234', $employee->extension);
        $this->assertSame(['https://www.linkedin.com/in/shadi'], $employee->socialLinks->pluck('url')->all());
        $this->assertNotNull($employee->getFirstMedia('photo'));

        // Only the audit log keeps the history, links and photo included.
        $entries = $this->audit($employee)->where('causer_id', $user->id)->get();
        $this->assertTrue($entries->contains(fn (Activity $entry) => ($entry->attribute_changes['old']['mobile_phone'] ?? null) === '+970 599 000 001'));
        $this->assertTrue($entries->contains(fn (Activity $entry) => isset($entry->attribute_changes['attributes']['social_links'])));

        // Emptied fields are cleared; links sent empty are removed.
        $this->actingAs($user->fresh())
            ->put($this->siteUrl('/ar/me'), $this->payload(['work_phone' => '', 'social_links' => '']))
            ->assertSessionHasNoErrors();
        $this->assertNull($employee->fresh()->work_phone);
        $this->assertCount(0, $employee->fresh()->socialLinks);
    }

    public function test_job_title_name_and_company_cannot_be_changed_by_the_employee(): void
    {
        $company = $this->makeCompany('Mazaya');
        $other = $this->makeCompany('Other');
        $department = $this->makeDepartment($company, 'Sales');
        [$employee, $user] = $this->linkedEmployee($company, 'Shadi', ['employee_number' => 'E-001']);
        [$colleague] = $this->linkedEmployee($company, 'Rami');

        $forbidden = [
            'id' => $colleague->id,
            'employee_id' => $colleague->id,
            'employee' => $colleague->id,
            'company_id' => $other->id,
            'department_id' => $department->id,
            'user_id' => $colleague->user_id,
            'employee_number' => 'E-999',
            'website' => 'https://example.com',
            'status' => 2,
            'job_title' => 'CEO',
            'translations' => ['en' => ['first_name' => 'Boss', 'last_name' => 'Boss', 'job_title' => 'CEO', 'work_location' => 'Paris']],
            'changes' => ['company_id' => ['old' => null, 'new' => $other->id]],
            'reviewed_by' => $user->id,
        ];

        // Nothing of their own to change: nothing is stored.
        $this->actingAs($user)->put($this->siteUrl('/ar/me'), $forbidden)->assertSessionHasNoErrors();
        $this->assertSame(0, ProfileRequest::withoutCompanyScope()->count());

        $request = $this->submit($user, $employee, $forbidden);
        $this->assertSame($employee->id, $request->employee_id);
        $this->assertSame($company->id, $request->company_id);
        $this->assertSame(ProfileRequestStatus::PENDING, $request->status);
        $this->assertNull($request->reviewed_by);
        $this->assertEqualsCanonicalizing(['work_phone', 'mobile_phone', 'extension', 'social_links'], array_keys($request->getAttribute('changes')));

        // Applied, with approval and without it: still only the employee's own four fields.
        $request->approve($this->companyAdmin($company));
        $company->update(['profile_approval_required' => false]);
        $this->actingAs($user->fresh())
            ->put($this->siteUrl('/ar/me'), [...$this->payload(), ...$forbidden, 'extension' => '77'])
            ->assertSessionHasNoErrors();

        $employee = $employee->fresh();
        $this->assertSame('77', $employee->extension);
        $this->assertSame($company->id, $employee->company_id);
        $this->assertSame($user->id, $employee->user_id);
        $this->assertNull($employee->department_id);
        $this->assertSame('E-001', $employee->employee_number);
        $this->assertNull($employee->website);
        $this->assertTrue($employee->isActive());
        $this->assertSame('Shadi Test', $employee->fullName('en'));
        $this->assertNull($employee->translate('en')->job_title);
        $this->assertNull($colleague->fresh()->mobile_phone);
    }

    public function test_second_submission_replaces_the_pending_one(): void
    {
        $company = $this->makeCompany('Mazaya');
        [$employee, $user] = $this->linkedEmployee($company, 'Shadi');
        $first = $this->submit($user, $employee, ['photo' => UploadedFile::fake()->image('me.png', 900, 600)]);
        $firstPath = $first->getFirstMedia('photo')->getPath();

        $second = $this->submit($user, $employee, ['mobile_phone' => '+970 599 222 222']);

        // A new row, not the same one changed: a reviewer looking at the first cannot approve
        // values they have not seen.
        $this->assertNotSame($first->id, $second->id);
        $this->assertNull(ProfileRequest::withoutCompanyScope()->find($first->id));
        $this->assertSame('+970 599 222 222', $second->getAttribute('changes')['mobile_phone']['new']);
        $this->actingAs($this->companyAdmin($company))
            ->post($this->siteUrl("/ar/admin/profile-requests/{$first->id}/approve"))
            ->assertNotFound();

        // The photo already sent goes along, until the employee takes it back.
        $this->assertNotNull($second->getFirstMedia('photo'));
        $this->assertFileDoesNotExist($firstPath);
        $third = $this->submit($user, $employee, ['remove_photo' => true]);
        $this->assertNull($third->getFirstMedia('photo'));
        $this->assertArrayNotHasKey('photo', $third->getAttribute('changes'));

        // Back to what the record says: nothing is left to review.
        $this->actingAs($user)
            ->put($this->siteUrl('/ar/me'), ['work_phone' => '', 'mobile_phone' => '', 'extension' => '', 'social_links' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $this->requestsOf($employee)->count());
    }

    public function test_reviewed_request_cannot_be_reviewed_again(): void
    {
        $company = $this->makeCompany('Mazaya');
        [$employee, $user] = $this->linkedEmployee($company, 'Shadi', ['mobile_phone' => '+970 599 000 001']);
        $admin = $this->companyAdmin($company);

        $rejected = $this->submit($user, $employee);
        $this->actingAs($admin)->post($this->siteUrl("/ar/admin/profile-requests/{$rejected->id}/reject"))->assertSessionHas('success');

        $this->actingAs($admin)
            ->post($this->siteUrl("/ar/admin/profile-requests/{$rejected->id}/approve"))
            ->assertSessionHas('error');
        $this->assertSame(ProfileRequestStatus::REJECTED, $rejected->fresh()->status);
        $this->assertSame('+970 599 000 001', $employee->fresh()->mobile_phone);

        $approved = $this->submit($user, $employee);
        $this->actingAs($admin)->post($this->siteUrl("/ar/admin/profile-requests/{$approved->id}/approve"))->assertSessionHas('success');
        $this->actingAs($admin)
            ->post($this->siteUrl("/ar/admin/profile-requests/{$approved->id}/reject"), ['note' => 'Too late'])
            ->assertSessionHas('error');
        $this->assertSame(ProfileRequestStatus::APPROVED, $approved->fresh()->status);
        $this->assertNull($approved->fresh()->review_note);

        // A request whose employee was deleted is not applied, and leaves the list.
        $orphan = $this->submit($user, $employee, ['mobile_phone' => '+970 599 333 333']);
        $employee->fresh()->delete();
        $this->actingAs($admin)
            ->post($this->siteUrl("/ar/admin/profile-requests/{$orphan->id}/approve"))
            ->assertSessionHas('error');
        $this->assertSame(ProfileRequestStatus::PENDING, $orphan->fresh()->status);
        $this->actingAs($admin)
            ->get($this->siteUrl('/ar/admin/profile-requests'))
            ->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 0));
    }

    public function test_request_of_other_company_is_404(): void
    {
        $own = $this->makeCompany('Own');
        $foreign = $this->makeCompany('Foreign');
        [$stranger, $strangerUser] = $this->linkedEmployee($foreign, 'Stranger');
        $request = $this->submit($strangerUser, $stranger);
        $admin = $this->companyAdmin($own);

        $this->actingAs($admin)
            ->get($this->siteUrl('/ar/admin/profile-requests'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 0));
        $this->actingAs($admin)->post($this->siteUrl("/ar/admin/profile-requests/{$request->id}/approve"))->assertNotFound();
        $this->actingAs($admin)->post($this->siteUrl("/ar/admin/profile-requests/{$request->id}/reject"))->assertNotFound();

        $this->assertSame(ProfileRequestStatus::PENDING, $request->fresh()->status);
        $this->assertNull($stranger->fresh()->mobile_phone);

        // A Super Admin in "All companies" reviews any of them.
        $this->actingAs($this->superAdmin())
            ->withSession([CurrentCompany::SESSION_KEY => null])
            ->post($this->siteUrl("/ar/admin/profile-requests/{$request->id}/approve"))
            ->assertSessionHas('success');
        $this->assertSame('+970 599 123 456', $stranger->fresh()->mobile_phone);
    }

    public function test_user_without_permission_gets_403(): void
    {
        $company = $this->makeCompany('Mazaya');
        [$employee, $user] = $this->linkedEmployee($company, 'Shadi');
        $request = $this->submit($user, $employee);

        $itAdmin = User::factory()->create();
        $itAdmin->assignRole(UserRole::IT_ADMIN->value);
        $itAdmin->companies()->attach($company->id);

        foreach ([$itAdmin, $user] as $actor) {
            $this->actingAs($actor)->get($this->siteUrl('/ar/admin/profile-requests'))->assertForbidden();
            $this->actingAs($actor)->post($this->siteUrl("/ar/admin/profile-requests/{$request->id}/approve"))->assertForbidden();
            $this->actingAs($actor)->post($this->siteUrl("/ar/admin/profile-requests/{$request->id}/reject"))->assertForbidden();
        }

        $this->assertSame(ProfileRequestStatus::PENDING, $request->fresh()->status);

        // Staff have no /me to change.
        $this->actingAs($itAdmin)->put($this->siteUrl('/ar/me'), $this->payload())->assertForbidden();
        $this->post($this->siteUrl('/logout'));
        $this->put($this->siteUrl('/ar/me'), $this->payload())->assertRedirect(route('login'));
    }

    /**
     * The proposed photo is a fresh private JPEG, reached only through its signed link: not by its
     * uuid, not even through a signed link to an employee's photo.
     */
    public function test_proposed_photo_is_private(): void
    {
        $company = $this->makeCompany('Mazaya');
        [$employee, $user] = $this->linkedEmployee($company, 'Shadi');
        $media = $this->submit($user, $employee, ['photo' => UploadedFile::fake()->image('me.png', 2400, 1600)])->getFirstMedia('photo');

        $this->assertSame('media-private', $media->disk);
        $this->assertSame('image/jpeg', $media->mime_type);
        $this->assertSame(1200, getimagesize($media->getPath())[0]);

        $url = route('profile-request-photos.show', ['uuid' => $media->uuid]);
        $this->get($url)->assertForbidden();
        $this->get($url.'?signature=forged')->assertForbidden();
        $this->get(URL::temporarySignedRoute('employee-photos.show', now()->addHour(), ['uuid' => $media->uuid, 'conversion' => 'signature'], absolute: false))->assertNotFound();

        $signed = $media->model->photoUrl();
        $this->get($signed)->assertOk();
        $this->travel(2)->hours();
        $this->get($signed)->assertForbidden();
    }

    /**
     * The review permission is a group of its own: seeding again on a live platform gives it to a
     * Company Admin role that already has other Employee permissions, and changes nothing else.
     */
    public function test_seeder_gives_company_admin_the_review_permission(): void
    {
        $role = Role::findByName(UserRole::COMPANY_ADMIN->value);
        $this->assertTrue($role->hasPermissionTo(self::PERMISSION));

        Permission::findByName(self::PERMISSION)->delete();
        $role->revokePermissionTo('Employee Delete');

        $this->seed(PermissionSeeder::class);

        $role = Role::findByName(UserRole::COMPANY_ADMIN->value);
        $this->assertTrue($role->hasPermissionTo(self::PERMISSION));
        $this->assertFalse($role->hasPermissionTo('Employee Delete'));
        $this->assertFalse(Role::findByName(UserRole::IT_ADMIN->value)->hasPermissionTo(self::PERMISSION));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'work_phone' => '02 222 3333',
            'mobile_phone' => '+970 599 123 456',
            'extension' => '1234',
            'social_links' => [['platform' => SocialPlatform::LINKEDIN->value, 'url' => 'https://www.linkedin.com/in/shadi']],
            ...$overrides,
        ];
    }

    /**
     * The employee sends the form; the request it made.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function submit(User $user, Employee $employee, array $overrides = []): ProfileRequest
    {
        $this->actingAs($user)
            ->put($this->siteUrl('/ar/me'), $this->payload($overrides))
            ->assertSessionHasNoErrors();

        return $this->requestsOf($employee)->where('status', ProfileRequestStatus::PENDING)->sole();
    }

    private function requestsOf(Employee $employee): Builder
    {
        return ProfileRequest::withoutCompanyScope()->where('employee_id', $employee->id);
    }

    private function audit(Employee|ProfileRequest $record): Builder
    {
        return Activity::query()->where('subject_type', $record->getMorphClass())->where('subject_id', $record->id);
    }
}
