<?php

namespace Modules\Mail\Http\Requests\Admin;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Modules\Core\Support\CurrentCompany;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\Domain;
use Modules\Mail\Enums\AccountStatus;
use Modules\Mail\Enums\AccountType;

class AccountRequest extends FormRequest
{
    /** The largest quota a record may say, in MB (1 TB). */
    public const MAX_QUOTA_MB = 1048576;

    /**
     * The route's `can` middleware checked the permission; the policy decides on this account.
     */
    public function authorize(): bool
    {
        $account = $this->route('account');

        return $account instanceof Account
            ? $this->user()->can('update', $account)
            : $this->user()->can('create', Account::class);
    }

    /**
     * A new account goes into the current company: without one (a Super Admin in "All
     * companies") the admin is asked to pick one first, and a page opened for another company is
     * refused; nothing else is checked then.
     * The part before @ is saved trimmed and in lower case.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->route('account') instanceof Account) {
            app(CurrentCompany::class)->requireConfirmed($this);
        }

        if (is_string($this->input('local_part'))) {
            $this->merge(['local_part' => Str::lower(trim($this->input('local_part')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $locales = array_keys(config('app.locales'));

        return [
            'local_part' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9]([a-z0-9._-]{0,62}[a-z0-9])?$/', $this->uniqueAddress()],
            'domain_id' => ['required', 'integer', CurrentCompany::exists(config('mail.table_prefix') . 'domains')->withoutTrashed()],
            'employee_id' => ['nullable', 'integer', CurrentCompany::exists(config('employee.table_prefix') . 'employees')->withoutTrashed()],
            'type' => ['required', new Enum(AccountType::class)],
            'status' => ['required', new Enum(AccountStatus::class)],
            'quota_mb' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_QUOTA_MB],
            'signature_locales' => ['sometimes', 'required', 'array'],
            'signature_locales.*' => ['string', 'distinct', Rule::in($locales)],
            'default_signature_locale' => ['required_with:signature_locales', Rule::in($locales), $this->chosenLocale()],
            // كلمة مرور صندوق البريد لا تُستقبل ولا تُحفظ أبداً
            'password' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'local_part' => __('Mail address'),
            'domain_id' => __('Domain'),
            'employee_id' => __('Employee'),
            'type' => __('Type'),
            'status' => __('Status'),
            'quota_mb' => __('Quota (MB)'),
            'signature_locales' => __('Signature language'),
            'signature_locales.*' => __('Signature language'),
            'default_signature_locale' => __('Main language'),
            'password' => __('Password'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'local_part.regex' => __('Use small English letters, numbers, dots, dashes and underscores, starting and ending with a letter or number.'),
            'password.prohibited' => __('Mailbox passwords are never saved here.'),
        ];
    }

    /**
     * The default signature is one of those the account has.
     */
    private function chosenLocale(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($this->has('signature_locales') && ! in_array($value, (array) $this->input('signature_locales'), true)) {
                $fail(__('Choose one of the signature languages of this account.'));
            }
        };
    }

    /**
     * One record per address, deleted records included (the columns are unique); one whose domain was
     * renamed still holds its part before @. A deleted one the admin reaches can be restored.
     */
    private function uniqueAddress(): Closure
    {
        $account = $this->route('account');

        return function (string $attribute, mixed $value, Closure $fail) use ($account): void {
            $domain = Domain::query()->find($this->input('domain_id'));

            if (! $domain instanceof Domain) {
                return;
            }

            $taken = Account::withoutCompanyScope()
                ->withTrashed()
                ->where(fn ($query) => $query
                    ->where('email', $value.'@'.$domain->name)
                    ->orWhere(fn ($query) => $query->where('domain_id', $domain->id)->where('local_part', (string) $value)))
                ->when($account instanceof Account, fn ($query) => $query->whereKeyNot($account->id))
                ->first();

            if ($taken !== null) {
                $fail($taken->trashed() && app(CurrentCompany::class)->reaches($taken->company_id)
                    ? __('This address is among the deleted account records. Show the deleted ones in the list to restore it.')
                    : __('This address is already recorded.'));
            }
        };
    }
}
