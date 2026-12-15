<?php

namespace Modules\Company\Entities;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Modules\Company\Enums\CompanyStatus;
use Modules\Core\Entities\User;
use Modules\Core\Services\ImageService;
use Modules\Mail\Entities\Domain;
use Modules\Signature\Traits\HasSignatureImage;
use Modules\Signature\Traits\HasSignatureTemplate;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Company extends Model implements TranslatableContract, HasMedia
{
    use HasFactory;
    use InteractsWithMedia;
    use Translatable;
    use SoftDeletes;
    use LogsActivity;
    use HasSignatureImage;
    use HasSignatureTemplate;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable(config('company.table_prefix') . 'companies');
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'slug',
        'website',
        'primary_color',
        'secondary_color',
        'phone',
        'profile_approval_required',
        'status',
        'signature_template_id',
        'created_by',
    ];

    /**
     * Defaults as in the migration, so a new model knows them before it is saved.
     */
    protected $attributes = [
        'primary_color' => '#1B2A5E',
        'secondary_color' => '#A88433',
        'profile_approval_required' => true,
        'status' => 1,
    ];

    protected $casts = [
        'status' => CompanyStatus::class,
        'profile_approval_required' => 'boolean',
    ];

    public $translatedAttributes = [
        'name',
        'legal_name',
        'address',
        'description',
    ];

    public $useTranslationFallback = true;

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
     * Anyone but a Super Admin reaches only their own active companies: another company's id, or a
     * suspended one's, is a 404. A company that stops being active signs out the people who have no
     * other active company; nothing else about them changes.
     */
    protected static function booted(): void
    {
        static::addGlobalScope('allowed', function (Builder $query): void {
            $user = auth()->user();

            if ($user instanceof User && ! $user->isSuperAdmin()) {
                $query->whereIn($query->qualifyColumn('id'), $user->activeCompanyIds());
            }
        });

        static::updated(function (Company $company): void {
            if ($company->wasChanged('status') && ! $company->isActive()) {
                $company->users()->get()
                    ->filter(fn (User $user) => $user->isSuspendedWithItsCompanies())
                    ->each(fn (User $user) => $user->endSessions());
            }
        });
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The staff who may manage this company (Super Admins need no row: they reach every company).
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, config('company.table_prefix') . 'company_user')->withTimestamps();
    }

    /**
     * The company's mail domains. Like every tenant relation it goes through the current-company
     * scope: checks that must see them all use withoutCompanyScope().
     */
    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class, 'company_id');
    }

    public function isActive(): bool
    {
        return $this->status === CompanyStatus::ACTIVE;
    }

    /**
     * The logo, re-encoded by ImageService as a PNG at most 600px wide (mail clients show PNG;
     * no metadata survives). Replaces the previous one.
     */
    public function addLogo(UploadedFile $file): void
    {
        $path = ImageService::reencode($file->getRealPath(), 'png', 600);

        $this->addMedia($path)
            ->usingFileName(Str::random(20) . '.png')
            ->toMediaCollection('logo');
    }

    /**
     * The logo's address inside signatures: the same one for good, whatever the logo is later.
     * Null without a logo.
     */
    public function signatureLogoUrl(): ?string
    {
        return $this->hasMedia('logo') ? $this->signatureImageUrl('logo') : null;
    }

    /**
     * The file behind signatureLogoUrl(), or null when there is none.
     */
    public function signatureLogoPath(): ?string
    {
        $path = $this->getFirstMedia('logo')?->getPath();

        return $path !== null && is_file($path) ? $path : null;
    }

    /**
     * The favicon: a 64×64 PNG cropped from the centre. Replaces the previous one.
     */
    public function addFavicon(UploadedFile $file): void
    {
        $path = ImageService::reencode($file->getRealPath(), 'png', 64, square: true);

        $this->addMedia($path)
            ->usingFileName(Str::random(20) . '.png')
            ->toMediaCollection('favicon');
    }

    public function registerMediaCollections(): void
    {
        // SVG مستبعد: قد يحمل سكربتات
        $this->addMediaCollection('logo')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);

        $this->addMediaCollection('favicon')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }
}
