<?php

namespace Modules\Employee\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Employee\Entities\Employee;

class InvitationController extends Controller
{
    /**
     * E-mails the employee a link to choose a password for their own area (Employee::invite), at
     * the address given or, without one, at their first personal mail account. Another company's
     * employee is a 404 through the company scope.
     */
    public function store(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorize('update', $employee);

        $data = $request->validate([
            'email' => ['nullable', 'string', 'email', 'max:255'],
        ], [], ['email' => __('Email')]);

        $email = ($data['email'] ?? null) ?: $employee->defaultInviteEmail()
            ?? throw ValidationException::withMessages(['email' => __('Write the employee\'s e-mail. They have no personal mail account yet.')]);

        $user = $employee->invite($email);

        return back()->with('success', __('The invitation was sent to :email.', ['email' => $user->email]));
    }
}
