<?php

namespace Modules\Signature\Entities;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Company\Entities\Company;
use Modules\Company\Enums\CompanyStatus;
use Modules\Core\Entities\User;
use Modules\Core\Support\CurrentCompany;
use Modules\Employee\Entities\Department;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Enums\EmployeeStatus;
use Modules\Mail\Entities\Domain;
use Modules\Mail\Enums\AccountStatus;
use Modules\Mail\Enums\AccountType;
use Modules\Signature\Enums\TemplateStatus;
use Modules\Signature\Support\PendingSignatures;
use Modules\Signature\Support\SignatureSettings;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A signature template: one of the built-in layouts with its settings. It belongs to one company,
 * or to every company (`company_id` null, "shared"): everyone may use a shared one that was
 * published, and only a Super Admin writes it or sees it before that. `layout` and `settings` are the draft; what signatures are made of is the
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
                ->where(fn (Builder $query) => $query
                    ->whereNull($column)
                    ->when($allowed !== null, fn (Builder $query) => $query->whereNotNull($query->qualifyColumn('current_version_id'))))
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

    /**
     * Whether signatures are made from it: published, not archived, not deleted.
     */
    public function isLive(): bool
    {
        return $this->status === TemplateStatus::PUBLISHED && $this->current_version_id !== null && ! $this->trashed();
    }

    /**
     * Whether the draft says something else than what was published last.
     */
    public function hasUnpublishedChanges(): bool
    {
        $version = $this->currentVersion;

        return $version === null || ! $this->draftIs($version->layout, $version->settings);
    }

    /**
     * Whether the draft is exactly this layout with these settings.
     *
     * @param  array<string, mixed>  $settings
     */
    public function draftIs(string $layout, array $settings): bool
    {
        return $layout === $this->layout && SignatureSettings::normalize($settings) === SignatureSettings::normalize($this->settings);
    }

    /**
     * What the template is now, in a few letters: a page sends back the one it was opened with, and
     * another one means someone saved, published or archived since. Made of the content, not of
     * `updated_at`, which does not tell two saves in one second apart.
     */
    public function revision(): string
    {
        return hash('xxh128', (string) json_encode([
            $this->name,
            $this->layout,
            $this->is_locked,
            SignatureSettings::normalize($this->settings),
            $this->status->value,
            $this->current_version_id,
        ]));
    }

    /**
     * Freezes the draft as the next version; the signatures of every account that uses the template
     * are drawn from it. Brings an archived template back too.
     */
    public function publish(User $by): TemplateVersion
    {
        return $this->release($by, 'published', 'This signature template was published', fn (Template $template): array => [
            'layout' => $template->layout,
            'settings' => $template->settings,
        ]);
    }

    /**
     * Publishes a copy of an older version as a new one: history is never rewritten. The draft goes
     * back with it, so the page shows what the signatures show.
     */
    public function rollback(TemplateVersion $version, User $by): TemplateVersion
    {
        if ($version->template_id !== $this->id) {
            throw new LogicException('This version belongs to another template.');
        }

        return $this->release($by, 'rolled-back', 'An older version of this signature template was published again', fn (): array => [
            'layout' => $version->layout,
            'settings' => $version->settings,
        ]);
    }

    /**
     * Takes the template out of use without losing where it was given: its accounts fall back to the
     * next template, or have no signature. Publishing it again undoes this.
     */
    public function archive(): void
    {
        $this->update(['status' => TemplateStatus::ARCHIVED]);

        app(PendingSignatures::class)->add('template', $this->id);
    }

    /**
     * One new version, the row locked: two people publishing at once take turns. Audited once, with
     * the version before and after.
     *
     * @param  callable(Template): array{layout: string, settings: array<string, mixed>}  $content
     */
    private function release(User $by, string $event, string $description, callable $content): TemplateVersion
    {
        $version = DB::transaction(function () use ($by, $event, $description, $content): TemplateVersion {
            $template = static::withoutCompanyScope()->lockForUpdate()->findOrFail($this->id);
            $old = $template->currentVersion?->version;
            ['layout' => $layout, 'settings' => $settings] = $content($template);
            $settings = SignatureSettings::normalize($settings);

            $version = $template->versions()->create([
                'version' => (int) $template->versions()->max('version') + 1,
                'layout' => $layout,
                'settings' => $settings,
                'published_at' => now(),
                'published_by' => $by->id,
            ]);

            $template->forceFill([
                'layout' => $layout,
                'settings' => $settings,
                'status' => TemplateStatus::PUBLISHED,
                'current_version_id' => $version->id,
            ])->saveQuietly();

            activity(class_basename($this))
                ->performedOn($template)
                ->causedBy($by)
                ->event($event)
                ->withChanges(['old' => ['version' => $old], 'attributes' => ['version' => $version->version]])
                ->log($description);

            app(PendingSignatures::class)->add('template', $template->id);

            return $version;
        });

        $this->refresh();

        return $version;
    }

    /**
     * Whether it is given to any company, department, domain or employee, published or not.
     */
    public function isInUse(): bool
    {
        return collect($this->targets())->contains(fn (Builder $query) => $query->where('signature_template_id', $this->id)->exists());
    }

    /**
     * Where the template is given inside one company.
     *
     * @return array{company: bool, departments: list<int>, domains: list<int>, employees: list<int>}
     */
    public function assignments(int $companyId): array
    {
        $ids = array_map(fn (Builder $query) => $query->where('signature_template_id', $this->id)->orderBy('id')->pluck('id')->all(), $this->targets($companyId));

        return [...$ids, 'company' => $ids['company'] !== []];
    }

    /**
     * Gives the template to exactly these inside one company: the ones left out lose it, everyone
     * else keeps the template they have. A draft may wait where there is none, and never takes the
     * place of a published one: those signatures would go until it is published. Each record is
     * audited with its own change.
     *
     * @param  array{company: bool, departments: list<int>, domains: list<int>, employees: list<int>}  $given
     */
    public function assignTo(int $companyId, array $given): void
    {
        DB::transaction(function () use ($companyId, $given): void {
            foreach ($this->targets($companyId) as $key => $query) {
                $ids = $key === 'company' ? ($given['company'] ? [$companyId] : []) : array_map('intval', $given[$key]);

                $records = $query
                    ->where(fn (Builder $query) => $query->whereIn('id', $ids)->orWhere('signature_template_id', $this->id))
                    ->with(['signatureTemplate' => fn ($query) => $query->withoutCompanyScope()])
                    ->lockForUpdate()
                    ->get();

                foreach ($records as $record) {
                    $keep = in_array($record->id, $ids, true);

                    if ($keep && $record->signature_template_id !== $this->id && ! $this->isLive() && $record->signatureTemplate?->isLive()) {
                        throw ValidationException::withMessages([$key => __('This template is not published yet, and some of the chosen ones already have a published template. Publish it first.')]);
                    }

                    $record->update(['signature_template_id' => $keep ? $this->id : null]);
                }
            }
        });
    }

    /**
     * The mail accounts among these that are signed with this template, taking it as published: the
     * rules of SignatureSource in one query, to say how many accounts publishing changes.
     *
     * @param  Builder  $accounts  a query of mail accounts: the viewer's own, or every company's
     */
    public function signedAccounts(Builder $accounts): Builder
    {
        $live = self::liveIds()->push($this->id);

        return self::signed($accounts)->whereRaw(self::signedWith($live).' = ?', [$this->id]);
    }

    /**
     * How many of these mail accounts each published template signs, all in one query.
     *
     * @param  Builder  $accounts  a query of mail accounts: the viewer's own, or every company's
     * @return Collection<int, int> template id => accounts; a template that signs none is not there
     */
    public static function signedCounts(Builder $accounts): Collection
    {
        $live = self::liveIds();

        return $live->isEmpty() ? collect() : self::signed($accounts)
            ->toBase()
            ->selectRaw(self::signedWith($live).' as template_id, COUNT(*) as accounts')
            ->groupBy('template_id')
            ->havingNotNull('template_id')
            ->pluck('accounts', 'template_id');
    }

    /**
     * @return Collection<int, int>
     */
    private static function liveIds(): Collection
    {
        return static::withoutCompanyScope()
            ->where('status', TemplateStatus::PUBLISHED)
            ->whereNotNull('current_version_id')
            ->pluck('id');
    }

    /**
     * The template an account is signed with (SignatureSource::template()), as SQL over signed().
     *
     * @param  Collection<int, int>  $live
     */
    private static function signedWith(Collection $live): string
    {
        $ids = $live->implode(',');
        $levels = array_map(fn (string $alias) => "IF({$alias}.signature_template_id IN ({$ids}), {$alias}.signature_template_id, NULL)", ['e', 'd', 'm', 'c']);

        return 'COALESCE('.implode(', ', $levels).')';
    }

    /**
     * The accounts that may have a signature (SignatureSource::isAllowed()), joined with where a
     * template may be given: e(mployee), d(epartment), m(ail domain), c(ompany).
     */
    private static function signed(Builder $accounts): Builder
    {
        $table = $accounts->getModel()->getTable();

        return $accounts
            ->leftJoin(config('employee.table_prefix') . 'employees as e', fn ($join) => $join->on('e.id', '=', "{$table}.employee_id")->where("{$table}.type", '<>', AccountType::SHARED->value))
            ->leftJoin(config('employee.table_prefix') . 'departments as d', fn ($join) => $join->on('d.id', '=', 'e.department_id')->whereNull('d.deleted_at'))
            ->leftJoin(config('mail.table_prefix') . 'domains as m', fn ($join) => $join->on('m.id', '=', "{$table}.domain_id")->whereNull('m.deleted_at'))
            ->join(config('company.table_prefix') . 'companies as c', 'c.id', '=', "{$table}.company_id")
            ->whereNull('c.deleted_at')
            ->where('c.status', CompanyStatus::ACTIVE->value)
            ->whereIn("{$table}.status", [AccountStatus::PENDING->value, AccountStatus::ACTIVE->value])
            ->where(fn (Builder $query) => $query
                ->whereNull("{$table}.employee_id")
                ->orWhere("{$table}.type", AccountType::SHARED->value)
                ->orWhere(fn (Builder $query) => $query->whereNull('e.deleted_at')->where('e.status', EmployeeStatus::ACTIVE->value)));
    }

    /**
     * Everything that can have a template, of every company or of one.
     *
     * @return array{company: Builder, departments: Builder, domains: Builder, employees: Builder}
     */
    private function targets(?int $companyId = null): array
    {
        return [
            'company' => Company::withoutGlobalScope('allowed')->when($companyId !== null, fn (Builder $query) => $query->whereKey($companyId)),
            'departments' => $companyId === null ? Department::withoutCompanyScope() : Department::forCompany($companyId),
            'domains' => $companyId === null ? Domain::withoutCompanyScope() : Domain::forCompany($companyId),
            'employees' => $companyId === null ? Employee::withoutCompanyScope() : Employee::forCompany($companyId),
        ];
    }
}
