<?php

namespace Modules\Core\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;
use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
use Modules\Core\Support\CurrentCompany;

/**
 * A row owned by one company (`company_id`). Every query is limited to the companies the signed-in
 * user may reach and to the current company, so another company's id is a 404 everywhere, route
 * model binding included. With nobody signed in nothing is visible: jobs and console commands say
 * which company they work on (forCompany) or lift the limit on purpose (withoutCompanyScope).
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $query): void {
            $column = $query->qualifyColumn('company_id');
            $user = auth()->user();

            if (! $user instanceof User) {
                $query->whereRaw('1 = 0');

                return;
            }

            $current = app(CurrentCompany::class);
            $allowed = $current->allowedIds($user);

            if ($allowed !== null) {
                $query->whereIn($column, $allowed);
            }

            if (($id = $current->id()) !== null) {
                $query->where($column, $id);
            }
        });

        // سجل جديد يأخذ الشركة الحالية، ولا يُنشأ أبداً بلا شركة أو في شركة لا يصلها المستخدم
        static::creating(function (Model $model): void {
            $current = app(CurrentCompany::class);

            if (empty($model->company_id)) {
                $model->company_id = $current->require();
            }

            $user = auth()->user();
            $allowed = $user instanceof User ? $current->allowedIds($user) : null;

            if ($allowed !== null && ! in_array((int) $model->company_id, $allowed, true)) {
                throw ValidationException::withMessages(['company' => __('You cannot add records to this company.')]);
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    /**
     * The rows of one company, whoever is signed in (jobs, console). Explicit only.
     */
    public function scopeForCompany(Builder $query, int $companyId): Builder
    {
        return $query->withoutGlobalScope('company')->where($query->qualifyColumn('company_id'), $companyId);
    }

    /**
     * Every company's rows. Explicit only: for jobs and console commands that work across companies.
     */
    public function scopeWithoutCompanyScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope('company');
    }
}
