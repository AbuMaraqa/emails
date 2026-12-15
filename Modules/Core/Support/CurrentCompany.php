<?php

namespace Modules\Core\Support;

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
     * The companies the user may work in: null for a Super Admin (all of them).
     *
     * @return list<int>|null
     */
    public function allowedIds(User $user): ?array
    {
        return $user->isSuperAdmin() ? null : $user->companyIds();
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
