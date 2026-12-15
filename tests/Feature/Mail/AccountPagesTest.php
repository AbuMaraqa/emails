<?php

namespace Tests\Feature\Mail;

use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Support\CurrentCompany;
use Modules\Employee\Notifications\EmployeeInvitation;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\SyncLog;
use Modules\Mail\Enums\AccountStatus;
use Modules\Mail\Enums\AccountType;
use Modules\Mail\Enums\SyncStatus;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\MakesEmployees;
use Tests\DatabaseTestCase;

/**
 * Mail accounts are records: a company's admins record each mailbox on one of the company's domains
 * and link it to one of its employees. Nothing is done on the mail server: every server action
 * answers "not supported" and is logged. No password, anywhere.
 */
class AccountPagesTest extends DatabaseTestCase
{
    use MakesEmployees;

    public function test_company_admin_records_account_for_own_domain_and_employee(): void
    {
        $company = $this->makeCompany('Mazaya');
        $domain = $this->makeDomain($company, 'mazayaco.ps');
        $employee = $this->makeEmployee($company, 'Shadi', 'Maraqa');
        $admin = $this->companyAdmin($company);

        $this->actingAs($admin)->get($this->siteUrl('/ar/admin/accounts/add'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Mail/Account/Add')
                ->where('domainOptions.0.value', $domain->id)
                ->where('domainOptions.0.label', 'mazayaco.ps')
                ->where('employeeOptions.0.value', $employee->id));

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/accounts'), $this->payload($domain->id, $employee->id))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/ar/admin/accounts');

        $account = Account::query()->firstOrFail();
        $this->assertSame('shadi@mazayaco.ps', $account->email);
        $this->assertSame('shadi', $account->local_part);
        $this->assertSame($company->id, $account->company_id);
        $this->assertSame($employee->id, $account->employee_id);
        $this->assertSame(AccountType::PERSONAL, $account->type);
        $this->assertSame(AccountStatus::ACTIVE, $account->status);
        $this->assertSame(2048, $account->quota_mb);
        $this->assertSame($admin->id, $account->created_by);

        $this->actingAs($admin)->get($this->siteUrl('/en/admin/accounts'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Mail/Account/Index')
                ->where('table.meta.total', 1)
                ->where('table.data.0.email', 'shadi@mazayaco.ps')
                ->where('table.data.0.employee', 'Shadi Maraqa'));

        $this->actingAs($admin)->get($this->siteUrl("/en/admin/accounts/{$account->id}/edit"))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Mail/Account/Edit')
                ->where('account.email', 'shadi@mazayaco.ps')
                ->where('serverActions.supported', false));

        // The employee's page lists the account.
        $this->actingAs($admin)->get($this->siteUrl("/en/admin/employees/{$employee->id}/edit"))
            ->assertInertia(fn (Assert $page) => $page
                ->where('accounts.0.email', 'shadi@mazayaco.ps')
                ->where('defaultInviteEmail', 'shadi@mazayaco.ps'));

        // An invitation with no address goes to the employee's first personal account.
        Notification::fake();
        $this->actingAs($admin)
            ->post($this->siteUrl("/ar/admin/employees/{$employee->id}/invite"), ['email' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame('shadi@mazayaco.ps', $employee->fresh()->user->email);
        Notification::assertSentTo($employee->fresh()->user, EmployeeInvitation::class);

        // Deleting removes the record only, and says so.
        $this->actingAs($admin)->delete($this->siteUrl("/ar/admin/accounts/{$account->id}"))->assertForbidden();
        $this->actingAs($this->superAdmin())
            ->withSession([CurrentCompany::SESSION_KEY => $company->id])
            ->delete($this->siteUrl("/ar/admin/accounts/{$account->id}"))
            ->assertSessionHas('success', __('The account record was deleted. The mailbox on the server was not touched.'));
        $this->assertSoftDeleted($account);

        // A Super Admin in "All companies" is asked to pick a company first.
        $this->actingAs($this->superAdmin())
            ->withSession([CurrentCompany::SESSION_KEY => null])
            ->post($this->siteUrl('/ar/admin/accounts'), $this->payload($domain->id, null, ['local_part' => 'sales']))
            ->assertSessionHasErrors('company');
        $this->assertFalse(Account::withoutCompanyScope()->where('local_part', 'sales')->exists());
    }

    public function test_domain_of_other_company_rejected(): void
    {
        $own = $this->makeCompany('Own');
        $foreign = $this->makeCompany('Foreign');
        $foreignDomain = $this->makeDomain($foreign, 'foreign.ps');
        $admin = $this->companyAdmin($own);

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/accounts'), $this->payload($foreignDomain->id, null))
            ->assertSessionHasErrors('domain_id');
        $this->assertSame(0, Account::withoutCompanyScope()->count());

        // The add page offers only the own company's domains.
        $this->makeDomain($own, 'own.ps');
        $this->actingAs($admin)->get($this->siteUrl('/ar/admin/accounts/add'))
            ->assertInertia(fn (Assert $page) => $page->has('domainOptions', 1)->where('domainOptions.0.label', 'own.ps'));

        // From code, an account never lands in another company than its domain's.
        $this->expectException(ValidationException::class);
        $account = new Account(['company_id' => $own->id, 'domain_id' => $foreignDomain->id, 'local_part' => 'x']);
        $account->save();
    }

    public function test_employee_of_other_company_rejected(): void
    {
        $own = $this->makeCompany('Own');
        $foreign = $this->makeCompany('Foreign');
        $domain = $this->makeDomain($own, 'own.ps');
        $foreignEmployee = $this->makeEmployee($foreign, 'Stranger');
        $admin = $this->companyAdmin($own);

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/accounts'), $this->payload($domain->id, $foreignEmployee->id))
            ->assertSessionHasErrors('employee_id');
        $this->assertSame(0, Account::withoutCompanyScope()->count());

        // A Super Admin in "All companies" cannot link another company's employee either.
        $account = $this->makeAccount($domain, 'info');
        $this->actingAs($this->superAdmin())
            ->withSession([CurrentCompany::SESSION_KEY => null])
            ->put($this->siteUrl("/ar/admin/accounts/{$account->id}"), $this->payload($domain->id, $foreignEmployee->id, ['local_part' => 'info']))
            ->assertSessionHasErrors('employee_id');
        $this->assertNull($account->fresh()->employee_id);
    }

    public function test_account_of_other_company_is_404(): void
    {
        $own = $this->makeCompany('Own');
        $foreign = $this->makeCompany('Foreign');
        $this->makeAccount($this->makeDomain($own, 'own.ps'), 'mine');
        $foreignAccount = $this->makeAccount($this->makeDomain($foreign, 'foreign.ps'), 'theirs');
        $admin = $this->companyAdmin($own);
        $admin->givePermissionTo(['Mail Account Delete', 'Mail Account Suspend']);

        $this->actingAs($admin)->get($this->siteUrl('/en/admin/accounts'))
            ->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 1)->where('table.data.0.email', 'mine@own.ps'));

        $this->actingAs($admin)->get($this->siteUrl("/ar/admin/accounts/{$foreignAccount->id}/edit"))->assertNotFound();
        $this->actingAs($admin)->put($this->siteUrl("/ar/admin/accounts/{$foreignAccount->id}"), $this->payload($foreignAccount->domain_id, null, ['local_part' => 'hijack']))->assertNotFound();
        $this->actingAs($admin)->delete($this->siteUrl("/ar/admin/accounts/{$foreignAccount->id}"))->assertNotFound();
        $this->actingAs($admin)->post($this->siteUrl("/ar/admin/accounts/{$foreignAccount->id}/server/suspend"))->assertNotFound();

        $this->assertSame('theirs@foreign.ps', $foreignAccount->fresh()->email);
        $this->assertNotSoftDeleted($foreignAccount);
        $this->assertSame(0, SyncLog::query()->count());
    }

    public function test_address_is_unique_and_lower_case(): void
    {
        $company = $this->makeCompany('Mazaya');
        $domain = $this->makeDomain($company, 'mazayaco.ps');
        $admin = $this->companyAdmin($company);

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/accounts'), $this->payload($domain->id, null, ['local_part' => '  Sales.Team ']))
            ->assertSessionHasNoErrors();
        $this->assertSame('sales.team@mazayaco.ps', Account::query()->firstOrFail()->email);

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/accounts'), $this->payload($domain->id, null, ['local_part' => 'SALES.team']))
            ->assertSessionHasErrors('local_part');

        foreach (['.sales', 'sales.', 'sa les', 'sales@mazayaco.ps', 'مبيعات', str_repeat('a', 65), ''] as $local) {
            $this->actingAs($admin)
                ->post($this->siteUrl('/ar/admin/accounts'), $this->payload($domain->id, null, ['local_part' => $local]))
                ->assertSessionHasErrors('local_part');
        }

        $this->assertSame(1, Account::query()->count());

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/accounts'), $this->payload($domain->id, null, ['local_part' => 'big', 'quota_mb' => 1048577]))
            ->assertSessionHasErrors('quota_mb');
    }

    public function test_password_field_is_prohibited(): void
    {
        $company = $this->makeCompany('Mazaya');
        $domain = $this->makeDomain($company, 'mazayaco.ps');
        $admin = $this->companyAdmin($company);

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/accounts'), $this->payload($domain->id, null, ['password' => 'Secret-2026']))
            ->assertSessionHasErrors('password');
        $this->assertSame(0, Account::query()->count());

        $account = $this->makeAccount($domain, 'shadi');
        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/accounts/{$account->id}"), $this->payload($domain->id, null, ['local_part' => 'shadi', 'password' => 'Secret-2026']))
            ->assertSessionHasErrors('password');

        // No column, no attribute, no log.
        $this->assertSame([], array_values(array_filter(
            Schema::getColumnListing(config('mail.table_prefix') . 'accounts'),
            fn (string $column) => str_contains($column, 'pass'),
        )));
        $this->assertFalse(Activity::query()->where('properties', 'like', '%Secret-2026%')->exists());
        $this->assertFalse(SyncLog::query()->where('context', 'like', '%Secret-2026%')->exists());
    }

    public function test_server_action_reports_unsupported_and_logs(): void
    {
        $company = $this->makeCompany('Mazaya');
        $domain = $this->makeDomain($company, 'mazayaco.ps');
        $account = $this->makeAccount($domain, 'shadi');
        $before = $account->fresh()->getAttributes();

        // A Company Admin has no server actions by default.
        $admin = $this->companyAdmin($company);
        $this->actingAs($admin)->post($this->siteUrl("/ar/admin/accounts/{$account->id}/server/suspend"))->assertForbidden();

        $superAdmin = $this->superAdmin();
        $routes = ['create', 'suspend', 'activate', 'reset-password', 'delete'];

        foreach ($routes as $operation) {
            $this->actingAs($superAdmin)
                ->withSession([CurrentCompany::SESSION_KEY => $company->id])
                ->post($this->siteUrl("/ar/admin/accounts/{$account->id}/server/{$operation}"), $operation === 'delete' ? ['confirm_email' => 'shadi@mazayaco.ps'] : [])
                ->assertSessionHasNoErrors()
                ->assertSessionHas('error', __('This mail server does not support this action yet. Nothing was changed.'));
        }

        $logs = SyncLog::query()->orderBy('id')->get();
        $this->assertSame(['createMailbox', 'suspendMailbox', 'activateMailbox', 'resetMailboxPassword', 'deleteMailbox'], $logs->pluck('operation')->all());
        foreach ($logs as $log) {
            $this->assertSame(SyncStatus::UNSUPPORTED, $log->status);
            $this->assertSame($account->id, $log->account_id);
            $this->assertSame($company->id, $log->company_id);
            $this->assertSame($superAdmin->id, $log->created_by);
        }

        // Nothing else changed.
        $this->assertSame($before, $account->fresh()->getAttributes());

        // Delete on server asks to type the address first.
        $this->actingAs($superAdmin)
            ->withSession([CurrentCompany::SESSION_KEY => $company->id])
            ->post($this->siteUrl("/ar/admin/accounts/{$account->id}/server/delete"), ['confirm_email' => 'other@mazayaco.ps'])
            ->assertSessionHasErrors('confirm_email');
        $this->assertSame(5, SyncLog::query()->count());

        // A role given only Suspend may suspend but not delete on the server.
        $it = User::factory()->create();
        $it->assignRole(UserRole::IT_ADMIN->value);
        $it->companies()->attach($company->id);
        $it->givePermissionTo('Mail Account Suspend');
        $this->actingAs($it)->post($this->siteUrl("/ar/admin/accounts/{$account->id}/server/suspend"))->assertSessionHas('error');
        $this->actingAs($it)->post($this->siteUrl("/ar/admin/accounts/{$account->id}/server/delete"), ['confirm_email' => 'shadi@mazayaco.ps'])->assertForbidden();
    }

    public function test_domain_with_accounts_cannot_move_company(): void
    {
        $from = $this->makeCompany('From');
        $to = $this->makeCompany('To');
        $domain = $this->makeDomain($from, 'mazayaco.ps');
        $account = $this->makeAccount($domain, 'shadi');

        $this->actingAs($this->superAdmin())
            ->put($this->siteUrl("/ar/admin/domains/{$domain->id}"), ['name' => 'mazayaco.ps', 'company_id' => $to->id, 'dkim_selector' => '', 'active' => true])
            ->assertSessionHasErrors('company_id');
        $this->assertSame($from->id, $domain->fresh()->company_id);

        // Nor is it renamed: the addresses of its accounts are made of its name.
        $this->actingAs($this->superAdmin())
            ->put($this->siteUrl("/ar/admin/domains/{$domain->id}"), ['name' => 'mazaya.ps', 'company_id' => $from->id, 'dkim_selector' => '', 'active' => true])
            ->assertSessionHasErrors('name');
        $this->assertSame('mazayaco.ps', $domain->fresh()->name);

        // Once its accounts are deleted it moves.
        $account->delete();
        $this->actingAs($this->superAdmin())
            ->put($this->siteUrl("/ar/admin/domains/{$domain->id}"), ['name' => 'mazayaco.ps', 'company_id' => $to->id, 'dkim_selector' => '', 'active' => true])
            ->assertSessionHasNoErrors();
        $this->assertSame($to->id, $domain->fresh()->company_id);
    }

    public function test_employee_sees_own_accounts_on_me(): void
    {
        $company = $this->makeCompany('Mazaya');
        $domain = $this->makeDomain($company, 'mazayaco.ps');
        $user = User::factory()->create();
        $user->assignRole(UserRole::EMPLOYEE->value);
        $user->companies()->attach($company->id);
        $shadi = $this->makeEmployee($company, 'Shadi', 'Test', ['user_id' => $user->id]);
        $rami = $this->makeEmployee($company, 'Rami');

        $this->makeAccount($domain, 'shadi', ['employee_id' => $shadi->id]);
        $this->makeAccount($domain, 'sales', ['employee_id' => $shadi->id, 'type' => AccountType::SHARED]);
        $this->makeAccount($domain, 'rami', ['employee_id' => $rami->id]);

        $this->actingAs($user)->get($this->siteUrl('/en/me'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employee/Me/Index')
                ->has('accounts', 2)
                ->where('accounts.0.email', 'shadi@mazayaco.ps')
                ->where('accounts.1.email', 'sales@mazayaco.ps')
                ->missing('accounts.0.id'));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(int $domainId, ?int $employeeId, array $overrides = []): array
    {
        return array_replace([
            'company_id' => $this->firstCompanyId(),
            'local_part' => 'shadi',
            'domain_id' => $domainId,
            'employee_id' => $employeeId,
            'type' => AccountType::PERSONAL->value,
            'status' => AccountStatus::ACTIVE->value,
            'quota_mb' => 2048,
        ], $overrides);
    }

    private function makeAccount(\Modules\Mail\Entities\Domain $domain, string $localPart, array $attributes = []): Account
    {
        $account = new Account([
            'domain_id' => $domain->id,
            'local_part' => $localPart,
            ...$attributes,
        ]);
        $account->save();

        return $account;
    }
}
