<?php

namespace Modules\Signature\Traits;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;
use Modules\Company\Entities\Company;
use Modules\Signature\Entities\Template;

/**
 * A company, department, employee or domain that can have a signature template of its own
 * (`signature_template_id`). Which one an account gets: Account::signatureTemplate().
 */
trait HasSignatureTemplate
{
    /**
     * Whoever saves: the template is one of the record's own company, or a shared one. A record
     * that moves to another company (a domain) leaves the old company's template behind.
     * List this trait after BelongsToCompany, which gives a new record its company.
     */
    public static function bootHasSignatureTemplate(): void
    {
        $check = function (Model $model): void {
            if ($model->signature_template_id === null || ! $model->isDirty(['signature_template_id', 'company_id'])) {
                return;
            }

            $companyId = $model instanceof Company ? (int) $model->getKey() : (int) $model->company_id;

            if (Template::forCompany($companyId)->whereKey($model->signature_template_id)->exists()) {
                return;
            }

            if ($model->isDirty('signature_template_id')) {
                throw ValidationException::withMessages(['signature_template_id' => __('Choose a template of this company, or a shared one.')]);
            }

            $model->signature_template_id = null;
        };

        static::creating($check);
        static::updating($check);
    }

    public function signatureTemplate(): BelongsTo
    {
        return $this->belongsTo(Template::class, 'signature_template_id');
    }
}
