<?php

namespace Modules\Employee\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Employee\Entities\Employee;

class InvitationController extends Controller
{
    /**
     * E-mails the employee a link to choose a password for their own area (Employee::invite).
     * Another company's employee is a 404 through the company scope.
     */
    public function store(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorize('update', $employee);

        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ], [], ['email' => __('Email')]);

        $user = $employee->invite($data['email']);

        return back()->with('success', __('The invitation was sent to :email.', ['email' => $user->email]));
    }
}
