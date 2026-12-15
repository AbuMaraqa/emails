<?php

namespace Modules\Employee\Http\Requests\Me;

use Illuminate\Support\Arr;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Http\Requests\Admin\EmployeeRequest;

/**
 * What an employee may change at /me: the rules, names and messages of the admin's form, for the
 * self-editable fields alone. Any other key is dropped by validated().
 */
class ProfileRequest extends EmployeeRequest
{
    /**
     * Only ever the signed-in user's own record.
     */
    public function authorize(): bool
    {
        return $this->user()->employee !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->trimTexts();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return Arr::where(
            parent::rules(),
            // `remove_photo` takes back a proposed photo that still waits; it is never stored.
            fn ($rule, string $key) => in_array(strtok($key, '.'), [...Employee::SELF_EDITABLE, 'remove_photo'], true),
        );
    }
}
