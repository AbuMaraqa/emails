<?php

namespace Modules\Employee\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Core\Entities\User;
use Modules\Employee\Entities\Employee;

/**
 * Invites an employee to their own area: which company invites them, what it is for and a button to
 * choose a password. Sent in the language of their account (Employee::invite); the link is a token
 * of the `invitations` password broker.
 */
class EmployeeInvitation extends Notification
{
    public function __construct(
        public Employee $employee,
        #[\SensitiveParameter] public string $token,
    ) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $company = (string) $this->employee->company?->name;

        return (new MailMessage)
            ->subject(__('Invitation from :company to the employee area', ['company' => $company]))
            ->view(['employee::emails.invitation', 'employee::emails.invitation-text'], [
                'company' => $company,
                'name' => $this->employee->fullName(),
                'url' => route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]),
                'days' => intdiv((int) config('auth.passwords.invitations.expire'), 60 * 24),
            ]);
    }
}
