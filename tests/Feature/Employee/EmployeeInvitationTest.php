<?php

namespace Tests\Feature\Employee;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Notifications\EmployeeInvitation;
use Symfony\Component\Mime\Email;
use Tests\Concerns\MakesEmployees;
use Tests\DatabaseTestCase;

/**
 * The invitation e-mail: who invites, to what, a button to choose a password and how long it
 * works, in the employee's language. Its link lives three days; a "forgot password" link an hour.
 */
class EmployeeInvitationTest extends DatabaseTestCase
{
    use MakesEmployees;

    public function test_invitation_is_an_arabic_email_from_the_company(): void
    {
        $company = $this->makeCompany('Mazaya');
        $company->translateOrNew('ar')->fill(['name' => 'مزايا <التجارية>'])->save();
        $employee = $this->makeEmployee($company, 'Shadi', 'Maraqa');
        $employee->translateOrNew('ar')->fill(['first_name' => 'شادي', 'last_name' => 'مرقة'])->save();

        // The admin works in English: the e-mail is for the employee, in the platform's default language.
        $this->invite($employee, 'shadi@mazaya.ps', 'en');

        $email = $this->sentEmail();
        $html = (string) $email->getHtmlBody();

        $this->assertSame('دعوة من مزايا <التجارية> إلى صفحة الموظف', $email->getSubject());
        $this->assertStringContainsString('<html lang="ar" dir="rtl">', $html);
        $this->assertStringContainsString('مرحبًا شادي مرقة،', $html);
        $this->assertStringContainsString('مزايا &lt;التجارية&gt;', $html);
        $this->assertStringContainsString('اختيار كلمة المرور', $html);
        $this->assertStringContainsString('يعمل هذا الرابط لمدة 3 أيام.', $html);
        $this->assertMatchesRegularExpression('#href="[^"]+/reset-password/[0-9a-f]{64}\?email=shadi%40mazaya\.ps"#', $html);
        $this->assertStringContainsString('/reset-password/', (string) $email->getTextBody());
        $this->assertStringContainsString('مزايا <التجارية>', (string) $email->getTextBody());

        foreach ([$html, (string) $email->getTextBody()] as $body) {
            $this->assertStringNotContainsString('Reset Password', $body);
            $this->assertStringNotContainsString('Regards', $body);
        }

        $this->assertSame('ar', User::query()->where('email', 'shadi@mazaya.ps')->value('locale'));
    }

    public function test_invitation_follows_the_language_of_an_existing_account(): void
    {
        $company = $this->makeCompany('Mazaya');
        $employee = $this->makeEmployee($company, 'Shadi', 'Maraqa');
        $user = User::factory()->create(['email' => 'shadi@mazaya.ps', 'locale' => 'en']);
        $user->assignRole(UserRole::EMPLOYEE->value);

        $this->invite($employee, 'shadi@mazaya.ps', 'ar');

        $email = $this->sentEmail();
        $this->assertSame('Invitation from Mazaya to the employee area', $email->getSubject());
        $this->assertStringContainsString('<html lang="en" dir="ltr">', (string) $email->getHtmlBody());
        $this->assertStringContainsString('This link works for 3 days.', (string) $email->getHtmlBody());
    }

    public function test_invitation_link_works_for_three_days_through_the_reset_form(): void
    {
        Notification::fake();

        $employee = $this->makeEmployee($this->makeCompany('Mazaya'), 'Shadi');
        $token = $this->invitationToken($employee, 'shadi@mazaya.ps');
        $user = User::query()->where('email', 'shadi@mazaya.ps')->firstOrFail();

        $this->travel(71)->hours();
        $this->resetWith($user, $token, 'First-password-2026')->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('First-password-2026', $user->fresh()->password));

        // Once only.
        $this->resetWith($user, $token, 'Second-password-2026')->assertSessionHasErrors('email');

        $token = $this->invitationToken($employee, 'shadi@mazaya.ps');
        $this->travel(73)->hours();
        $this->resetWith($user, $token, 'Third-password-2026')->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('First-password-2026', $user->fresh()->password));
    }

    public function test_a_normal_reset_link_keeps_its_sixty_minutes(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $token = Password::createToken($user);
        $this->travel(61)->minutes();
        $this->resetWith($user, $token, 'New-password-2026')->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));

        $this->post($this->siteUrl('/forgot-password'), ['email' => $user->email]);
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token) {
            $token = $notification->token;

            return true;
        });
        $this->travel(59)->minutes();
        $this->resetWith($user, $token, 'New-password-2026')->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('New-password-2026', $user->fresh()->password));
    }

    /**
     * A password chosen from a "forgot password" link ends the invitation still waiting.
     */
    public function test_any_reset_by_link_ends_the_waiting_invitation(): void
    {
        Notification::fake();

        $invitation = $this->invitationToken($this->makeEmployee($this->makeCompany('Mazaya'), 'Shadi'), 'shadi@mazaya.ps');
        $user = User::query()->where('email', 'shadi@mazaya.ps')->firstOrFail();

        $this->resetWith($user, Password::createToken($user), 'Chosen-password-2026')->assertSessionHasNoErrors();
        $this->resetWith($user, $invitation, 'Other-password-2026')->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('Chosen-password-2026', $user->fresh()->password));
    }

    private function invite(Employee $employee, string $email, string $locale = 'ar'): void
    {
        $this->actingAs($this->companyAdmin($employee->company()->withoutGlobalScopes()->firstOrFail()))
            ->post($this->siteUrl("/{$locale}/admin/employees/{$employee->id}/invite"), ['email' => $email])
            ->assertSessionHasNoErrors();
        auth()->logout();
    }

    private function invitationToken(Employee $employee, string $email): string
    {
        $token = null;

        $this->invite($employee, $email);

        Notification::assertSentTo(User::query()->where('email', $email)->firstOrFail(), EmployeeInvitation::class, function (EmployeeInvitation $notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        return $token;
    }

    private function resetWith(User $user, string $token, string $password): \Illuminate\Testing\TestResponse
    {
        return $this->post($this->siteUrl('/reset-password'), [
            'token' => $token,
            'email' => $user->email,
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }

    private function sentEmail(): Email
    {
        $messages = Mail::mailer()->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);

        return $messages->first()->getOriginalMessage();
    }
}
