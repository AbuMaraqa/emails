<?php

namespace Tests\Feature\Core;

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Employee\Entities\Department;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Entities\ProfileRequest;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\Domain;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\MakesEmployees;
use Tests\DatabaseTestCase;

/**
 * The activity log shows every kind of record the platform audits, each to who may list it and
 * only for the companies they reach; deleted records keep their history.
 */
class ActivityLogSubjectsTest extends DatabaseTestCase
{
    use MakesEmployees;

    private const TYPES = [Company::class, Department::class, Employee::class, ProfileRequest::class, Domain::class, Account::class];

    public function test_company_admin_sees_the_entries_of_their_company_only(): void
    {
        $own = $this->recordsOf('Own');
        $foreign = $this->recordsOf('Foreign');
        $admin = $this->companyAdmin($own[Company::class]);

        $shown = $this->shownTo($admin);

        foreach (self::TYPES as $type) {
            $this->assertTrue($shown->contains(fn (Activity $activity) => $activity->subject_type === $type && $activity->subject_id === $own[$type]->id), "{$type} of the own company must be in the log.");
            $this->assertFalse($shown->contains(fn (Activity $activity) => $activity->subject_type === $type && $activity->subject_id === $foreign[$type]->id), "{$type} of another company must not be in the log.");
        }

        $this->actingAs($admin)
            ->get($this->siteUrl('/ar/admin/activity-log?filter[log_name]=Account'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('table.data.0.subject', 'حساب بريد')
                ->where('table.data.0.changes', fn ($changes) => collect($changes)->contains(fn ($change) => $change['key'] === 'email' && $change['new'] === 'info@own.ps')
                    && collect($changes)->contains(fn ($change) => $change['key'] === 'company_id' && $change['new'] === 'Own'))
                ->where('logNames', fn ($names) => collect($names)->contains(['value' => 'ProfileRequest', 'label' => 'طلب تعديل بيانات'])));

        // The Super Admin sees both.
        $all = $this->shownTo($this->superAdmin());
        foreach (self::TYPES as $type) {
            $this->assertTrue($all->contains(fn (Activity $activity) => $activity->subject_type === $type && $activity->subject_id === $foreign[$type]->id));
        }
    }

    /**
     * Soft-deleted records, and a profile request a newer one replaced (its row is gone).
     */
    public function test_deleted_records_keep_their_history(): void
    {
        $own = $this->recordsOf('Own');
        $foreign = $this->recordsOf('Foreign');

        foreach ([$own, $foreign] as $records) {
            foreach ([ProfileRequest::class, Account::class, Domain::class, Employee::class, Department::class] as $type) {
                $records[$type]->delete();
            }
        }

        $shown = $this->shownTo($this->companyAdmin($own[Company::class]))->where('event', 'deleted');

        foreach ([ProfileRequest::class, Account::class, Domain::class, Employee::class, Department::class] as $type) {
            $this->assertSame([$own[$type]->id], $shown->where('subject_type', $type)->pluck('subject_id')->values()->all(), $type);
        }
    }

    public function test_each_kind_needs_its_own_permission(): void
    {
        $own = $this->recordsOf('Own');

        // An IT Admin lists employees and mail accounts, nothing else.
        $itAdmin = User::factory()->create();
        $itAdmin->assignRole(UserRole::IT_ADMIN->value);
        $itAdmin->companies()->attach($own[Company::class]->id);

        $this->assertEqualsCanonicalizing([Employee::class, Account::class], $this->shownTo($itAdmin)->pluck('subject_type')->unique()->values()->all());
    }

    /**
     * A domain that came from another company brings none of that company's entries along.
     */
    public function test_history_from_another_company_is_not_shown(): void
    {
        $own = $this->makeCompany('Own');
        $foreign = $this->makeCompany('Foreign');
        $domain = $this->makeDomain($foreign, 'moved.ps');
        $domain->update(['company_id' => $own->id]);
        $domain->update(['dkim_selector' => 'mail']);

        $shown = $this->shownTo($this->companyAdmin($own))->where('subject_type', Domain::class);

        $this->assertSame([['dkim_selector' => 'mail']], $shown->map(fn (Activity $activity) => $activity->attribute_changes['attributes'])->values()->all());
    }

    /**
     * The entries the log page lists for $user.
     *
     * @return \Illuminate\Support\Collection<int, Activity>
     */
    private function shownTo(User $user): \Illuminate\Support\Collection
    {
        $rows = $this->actingAs($user)
            ->get($this->siteUrl('/ar/admin/activity-log?perPage=100'))
            ->assertOk()
            ->inertiaProps('table.data');

        return Activity::query()->whereKey(array_column($rows, 'id'))->get()->toBase();
    }

    /**
     * One audited record of every kind in a new company.
     *
     * @return array<class-string, Company|Department|Employee|ProfileRequest|Domain|Account>
     */
    private function recordsOf(string $name): array
    {
        $company = $this->makeCompany($name);
        $department = $this->makeDepartment($company, 'Sales');
        $employee = $this->makeEmployee($company, 'Shadi');
        $domain = $this->makeDomain($company, strtolower($name).'.ps');
        $account = new Account(['domain_id' => $domain->id, 'local_part' => 'info']);
        $account->save();
        $request = new ProfileRequest(['company_id' => $company->id, 'employee_id' => $employee->id, 'changes' => ['extension' => ['old' => null, 'new' => '100']]]);
        $request->save();

        return [
            Company::class => $company,
            Department::class => $department,
            Employee::class => $employee,
            ProfileRequest::class => $request,
            Domain::class => $domain,
            Account::class => $account,
        ];
    }
}
