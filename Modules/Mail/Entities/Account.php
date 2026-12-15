<?php

namespace Modules\Mail\Entities;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Core\Entities\User;
use Modules\Core\Traits\BelongsToCompany;
use Modules\Employee\Entities\Employee;
use Modules\Mail\Enums\AccountStatus;
use Modules\Mail\Enums\AccountType;
use Modules\Signature\Entities\Signature;
use Modules\Signature\Entities\Template;
use Modules\Signature\Support\SignatureSource;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * The record of one mailbox (`shadi@mazayaco.ps`) on a company's domain, linked to the employee
 * responsible for it. Its company is always its domain's. A record only: saving or deleting it
 * changes nothing on the mail server. No password, ever.
 */
class Account extends Model
{
    use HasFactory;
    use SoftDeletes;
    use LogsActivity;
    use BelongsToCompany;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable(config('mail.table_prefix') . 'accounts');
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'company_id',
        'domain_id',
        'employee_id',
        'local_part',
        'email',
        'type',
        'status',
        'signature_locales',
        'default_signature_locale',
        'quota_mb',
        'used_mb',
        'external_id',
        'last_synced_at',
        'created_by',
    ];

    /**
     * Defaults as in the migration, so a new model knows them before it is saved.
     */
    protected $attributes = [
        'type' => 1,
        'status' => 1,
        'default_signature_locale' => 'ar',
    ];

    protected $casts = [
        'type' => AccountType::class,
        'status' => AccountStatus::class,
        'signature_locales' => 'array',
        // Set and cleared by the RenderSignatures job.
        'signature_failed_at' => 'datetime',
        'quota_mb' => 'integer',
        'used_mb' => 'integer',
        'last_synced_at' => 'datetime',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly($this->getFillable()) // تسجيل الحقول القابلة للتعبئة فقط
            ->logOnlyDirty() // تسجيل الحقول المُعدّلة فقط
            ->dontLogEmptyChanges() // عدم حفظ سجلات فارغة
            ->setDescriptionForEvent(fn (string $eventName) => "This model has been {$eventName} and value ")
            ->useLogName(class_basename($this));
    }

    /**
     * Whoever saves (form, code, a later sync): the company is the domain's, the address is
     * `local_part@domain` in lower case, and the employee is one of the same company. An account
     * given another company than its domain's is refused. Runs before BelongsToCompany's check.
     */
    protected static function booted(): void
    {
        static::saving(function (Account $account): void {
            $domain = Domain::withoutCompanyScope()->withTrashed()->find($account->domain_id);

            if (! $domain instanceof Domain) {
                throw ValidationException::withMessages(['domain_id' => __('Choose a domain.')]);
            }

            if (! empty($account->company_id) && (int) $account->company_id !== $domain->company_id) {
                throw ValidationException::withMessages(['domain_id' => __('Choose a domain of this account\'s company.')]);
            }

            $account->company_id = $domain->company_id;
            $account->local_part = Str::lower(trim((string) $account->local_part));
            $account->email = $account->local_part.'@'.$domain->name;

            if ($account->employee_id !== null && $account->isDirty(['employee_id', 'company_id'])) {
                $sameCompany = Employee::withoutCompanyScope()
                    ->whereKey($account->employee_id)
                    ->where('company_id', $account->company_id)
                    ->exists();

                if (! $sameCompany) {
                    throw ValidationException::withMessages(['employee_id' => __('Choose an employee of this account\'s company.')]);
                }
            }
        });
    }

    /**
     * Matches the address or the employee's name in any language; the term is a LIKE pattern.
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $query->where(fn (Builder $query) => $query
            ->whereLike('email', $term)
            ->orWhereHas('employee.translations', fn (Builder $query) => $query
                ->whereLike('first_name', $term)
                ->orWhereLike('last_name', $term)
                ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$term])));
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class, 'domain_id');
    }

    /**
     * The employee responsible for the mailbox (a shared one too), or none.
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    /**
     * The finished signatures, one per language (the RenderSignatures job writes them).
     */
    public function signatures(): HasMany
    {
        return $this->hasMany(Signature::class, 'account_id');
    }

    /**
     * The languages this account signs in: the chosen ones the platform speaks, or its default
     * one while none is chosen.
     *
     * @return list<string>
     */
    public function signatureLocales(): array
    {
        $known = array_keys(config('app.locales'));

        return array_values(array_intersect($known, $this->signature_locales ?? []))
            ?: (in_array($this->default_signature_locale, $known, true) ? [$this->default_signature_locale] : ['ar']);
    }

    /**
     * The template this account's signature is made from: employee → department → domain → company,
     * the first one that is published; for a shared mailbox domain → company. Null when there is none.
     */
    public function signatureTemplate(): ?Template
    {
        return SignatureSource::of($this)->template();
    }

    /**
     * What was asked of the mail server for this account, newest first.
     */
    public function syncLogs(): HasMany
    {
        return $this->hasMany(SyncLog::class, 'account_id')->latest('id');
    }
}
