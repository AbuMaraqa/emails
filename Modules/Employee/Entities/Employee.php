<?php

namespace Modules\Employee\Entities;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Core\Entities\User;
use Modules\Core\Services\ImageService;
use Modules\Core\Traits\BelongsToCompany;
use Modules\Employee\Enums\EmployeeStatus;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A person working in one company. Names and titles are kept in every language; the photo is
 * private (served through signed links) except its signature size, which mail recipients load.
 */
class Employee extends Model implements TranslatableContract, HasMedia
{
    use HasFactory;
    use InteractsWithMedia;
    use Translatable;
    use SoftDeletes;
    use LogsActivity;
    use BelongsToCompany;

    /** The photo sizes, square, in pixels. */
    public const PHOTO_CONVERSIONS = ['avatar' => 96, 'signature' => 176, 'thumb' => 48];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable(config('employee.table_prefix') . 'employees');
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'company_id',
        'department_id',
        'user_id',
        'employee_number',
        'work_phone',
        'mobile_phone',
        'extension',
        'website',
        'status',
        'created_by',
    ];

    /**
     * Defaults as in the migration, so a new model knows them before it is saved.
     */
    protected $attributes = [
        'status' => 1,
    ];

    protected $casts = [
        'status' => EmployeeStatus::class,
    ];

    public $translatedAttributes = [
        'first_name',
        'last_name',
        'job_title',
        'work_location',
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
     * The department must be one of the employee's own company, whoever saves (form, import, code).
     * Runs after BelongsToCompany has given a new employee its company.
     */
    protected static function booted(): void
    {
        $check = function (Employee $employee): void {
            if ($employee->department_id === null || ! $employee->isDirty(['department_id', 'company_id'])) {
                return;
            }

            $sameCompany = Department::withoutCompanyScope()
                ->whereKey($employee->department_id)
                ->where('company_id', $employee->company_id)
                ->exists();

            if (! $sameCompany) {
                throw ValidationException::withMessages(['department_id' => __('Choose a department of this employee\'s company.')]);
            }
        };

        static::creating($check);
        static::updating($check);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    /**
     * The employee's sign-in, once they are invited.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function socialLinks(): HasMany
    {
        return $this->hasMany(SocialLink::class, 'employee_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * "First Last" in the given language (the current one by default), falling back like every
     * translated field.
     */
    public function fullName(?string $locale = null): string
    {
        $translation = $this->translate($locale ?? app()->getLocale());

        return trim(($translation?->first_name ?? '').' '.($translation?->last_name ?? ''));
    }

    public function isActive(): bool
    {
        return $this->status === EmployeeStatus::ACTIVE;
    }

    /**
     * The photo, re-encoded by ImageService as a JPEG of at most 1200px: no metadata (EXIF, GPS)
     * survives. Replaces the previous one; the sizes are made at once.
     */
    public function addPhoto(UploadedFile $file): void
    {
        $path = ImageService::reencode($file->getRealPath(), 'jpg', 1200);

        $this->addMedia($path)
            ->usingFileName(Str::random(20).'.jpg')
            ->toMediaCollection('photo');
    }

    /**
     * A link to the photo or one of its sizes (`original`, `avatar`, `signature`, `thumb`), or null
     * without a photo. Signed and short-lived, except the signature size: that one is public, at
     * a path nobody can guess, because mail recipients load it.
     */
    public function photoUrl(string $conversion = 'avatar'): ?string
    {
        $media = $this->getFirstMedia('photo');

        if (! $media instanceof Media) {
            return null;
        }

        $parameters = ['uuid' => $media->uuid, 'conversion' => $conversion];

        if ($conversion === 'signature') {
            return route('employee-photos.show', $parameters);
        }

        // يبقى الرابط نفسه داخل الساعة الواحدة فيستفيد المتصفح من النسخة المخزنة
        return URL::temporarySignedRoute('employee-photos.show', now()->startOfHour()->addHours(2), $parameters, absolute: false);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photo')
            ->singleFile()
            ->useDisk('media-private')
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        foreach (self::PHOTO_CONVERSIONS as $name => $size) {
            $this->addMediaConversion($name)
                ->fit(Fit::Crop, $size, $size)
                ->format('jpg')
                ->performOnCollections('photo')
                ->nonQueued();
        }
    }
}
