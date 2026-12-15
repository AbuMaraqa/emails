<?php

namespace Modules\Core\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;
use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;

/**
 * The company the admin works in, kept in the session (the header's company switcher). Lists and
 * forms work inside it, new records go into it, `exists` rules are limited to it. A Super Admin may
 * have none ("All companies"); anyone else always has one of their own (SetCurrentCompany).
 */
class CurrentCompany
{
    public const SESSION_KEY = 'current_company_id';

    public function id(): ?int
    {
        $id = session(self::SESSION_KEY);

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * The current company, read through Company's own scope: a forged session value never shows
     * a company the user may not reach.
     */
    public function company(): ?Company
    {
        $id = $this->id();

        return $id === null ? null : Company::query()->find($id);
    }

    public function set(?int $id): void
    {
        session([self::SESSION_KEY => $id]);
    }

    /**
     * The companies the user may work in: null for a Super Admin (all of them), the active ones of
     * their own for anyone else.
     *
     * @return list<int>|null
     */
    public function allowedIds(User $user): ?array
    {
        return $user->isSuperAdmin() ? null : $user->activeCompanyIds();
    }

    /**
     * Whether the signed-in user may work in this company, current or not: what a message may say
     * about one of its records.
     */
    public function reaches(int $companyId): bool
    {
        $user = auth()->user();
        $allowed = $user instanceof User ? $this->allowedIds($user) : [];

        return $allowed === null || in_array($companyId, $allowed, true);
    }

    /**
     * The current company's id, or a validation error on `company` asking to pick one: a record is
     * never created without its company.
     */
    public function require(): int
    {
        return $this->id() ?? throw ValidationException::withMessages([
            'company' => __('Choose a company first.'),
        ]);
    }

    /**
     * The current company, once the page the request comes from was opened for it. Every tab shares
     * the session: a page says which company it was opened for (`company_id`, empty for "All
     * companies"), and after another tab switched company it is refused, as is a request that does
     * not say. Called by whatever writes into "the current company".
     */
    public function confirm(Request $request): ?int
    {
        if (! $this->isConfirmed($request)) {
            throw ValidationException::withMessages([
                'company' => __('The current company changed since you opened this page. Reload the page and try again.'),
            ]);
        }

        return $this->id();
    }

    /**
     * Whether the page says which company it was opened for, and it is still the current one.
     */
    private function isConfirmed(Request $request): bool
    {
        $sent = $request->input('company_id');

        return $request->has('company_id')
            && ($sent === null || is_numeric($sent))
            && ($sent === null ? null : (int) $sent) === $this->id();
    }

    /**
     * confirm() for what needs one company: a Super Admin in "All companies" picks one first.
     * A live check speaks only of the field just left: without the right company it says nothing,
     * and the save refuses.
     */
    public function requireConfirmed(Request $request): int
    {
        if ($request->isPrecognitive() && ($this->id() === null || ! $this->isConfirmed($request))) {
            abort(204, headers: ['Precognition-Success' => 'true']);
        }

        $this->require();

        return (int) $this->confirm($request);
    }

    /**
     * An `exists` rule on a tenant table, limited to the current company, or to the user's own
     * companies while none is current. A Super Admin in "All companies" is not limited.
     */
    public static function exists(string $table, string $column = 'id'): Exists
    {
        $current = app(self::class);
        $user = auth()->user();
        $rule = Rule::exists($table, $column);

        $allowed = $user instanceof User ? $current->allowedIds($user) : [];

        if ($allowed !== null) {
            $rule->whereIn('company_id', $allowed);
        }

        if (($id = $current->id()) !== null) {
            $rule->where('company_id', $id);
        }

        return $rule;
    }
}
