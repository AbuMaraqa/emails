<?php

namespace Modules\Signature\Entities;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;
use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
use Modules\Core\Support\CurrentCompany;
use Modules\Signature\Enums\TemplateStatus;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A signature template: one of the built-in layouts with its settings. It belongs to one company,
 * or to every company (`company_id` null, "shared"): everyone may use a shared one and only a Super
 * Admin writes it. `layout` and `settings` are the draft; what signatures are made of is the
 * published version (currentVersion), which never changes.
 *
 * BelongsToCompany does not fit an owner that may be empty, so the template has the same scope of
 * its own: the companies in reach, the current one when there is one, and the shared templates.
 */
class Template extends Model
{
    use HasFactory;
    use SoftDeletes;
    use LogsActivity;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable(config('signature.table_prefix') . 'templates');
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'company_id',
        'name',
        'layout',
        'settings',
        'status',
        'is_locked',
        'created_by',
    ];

    /**
     * Defaults as in the migration, so a new model knows them before it is saved.
     */
    protected $attributes = [
        'settings' => '[]',
        'status' => 0,
        'is_locked' => false,
    ];

    protected $casts = [
        'settings' => 'array',
        'status' => TemplateStatus::class,
        'is_locked' => 'boolean',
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
     * Whoever saves: a shared template is made by a Super Admin (or by code with nobody signed in),
     * and a template never moves to another company.
     */
    protected static function booted(): void
    {
        static::addGlobalScope('company', function (Builder $query): void {
            $user = auth()->user();

            if (! $user instanceof User) {
                $query->whereRaw('1 = 0');

                return;
            }

            $column = $query->qualifyColumn('company_id');
            $current = app(CurrentCompany::class);
            $allowed = $current->allowedIds($user);
            $id = $current->id();

            if ($allowed === null && $id === null) {
                return;
            }

            $query->where(fn (Builder $query) => $query
                ->whereNull($column)
                ->orWhere(fn (Builder $query) => $query
                    ->when($allowed !== null, fn (Builder $query) => $query->whereIn($column, $allowed))
                    ->when($id !== null, fn (Builder $query) => $query->where($column, $id))));
        });

        static::creating(function (Template $template): void {
            $user = auth()->user();
            $allowed = $user instanceof User ? app(CurrentCompany::class)->allowedIds($user) : null;

            if ($allowed !== null && ! in_array((int) $template->company_id, $allowed, true)) {
                throw ValidationException::withMessages(['company' => __('You cannot add records to this company.')]);
            }
        });

        static::updating(function (Template $template): void {
            if ($template->isDirty('company_id')) {
                throw ValidationException::withMessages(['company' => __('A template stays in the company it was made for.')]);
            }
        });
    }

    /**
     * What one company may use, whoever is signed in (jobs, console): its own and the shared ones.
     */
    public function scopeForCompany(Builder $query, int $companyId): Builder
    {
        $column = $query->qualifyColumn('company_id');

        return $query->withoutGlobalScope('company')
            ->where(fn (Builder $query) => $query->where($column, $companyId)->orWhereNull($column));
    }

    /**
     * Every company's templates. Explicit only: for jobs and console commands.
     */
    public function scopeWithoutCompanyScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope('company');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Everything ever published, newest first.
     */
    public function versions(): HasMany
    {
        return $this->hasMany(TemplateVersion::class, 'template_id')->orderByDesc('version');
    }

    /**
     * The published version signatures are made of, or none.
     */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(TemplateVersion::class, 'current_version_id');
    }

    public function isShared(): bool
    {
        return $this->company_id === null;
    }
}
