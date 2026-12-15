<?php

namespace Modules\Employee\Entities;

use App\Support\Locales;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Enums\UserStatus;
use Modules\Core\Services\ImageService;
use Modules\Core\Traits\BelongsToCompany;
use Modules\Employee\Enums\EmployeeStatus;
use Modules\Employee\Enums\ProfileRequestStatus;
use Modules\Employee\Notifications\EmployeeInvitation;
use Modules\Mail\Entities\Account;
use Modules\Mail\Enums\AccountType;
use Modules\Signature\Traits\HasSignatureImage;
use Modules\Signature\Traits\HasSignatureTemplate;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Role;

/**
 * A person working in one company. Names and titles are kept in every language; the photo is
 * private (served through signed links); mail recipients load it at the address signatures hold.
 */
class Employee extends Model implements TranslatableContract, HasMedia
{
    use HasFactory;
    use InteractsWithMedia;
    use Translatable;
    use SoftDeletes;
    use LogsActivity;
    use BelongsToCompany;
    use HasSignatureImage;
    use HasSignatureTemplate;

    /** The photo sizes, square, in pixels. */
    public const PHOTO_CONVERSIONS = ['avatar' => 96, 'signature' => 176, 'thumb' => 48];

    /** What employees change themselves at /me; everything else is the admin's. */
    public const SELF_EDITABLE = ['work_phone', 'mobile_phone', 'extension', 'social_links', 'photo'];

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
        'signature_template_id',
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
     * Runs after BelongsToCompany has given a new employee its company. An employee who stops being
     * active, or is deleted, is signed out everywhere.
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

        // من ترك العمل أو أُوقف أو حُذف يُسجَّل خروجه من كل مكان، أيًّا كانت طريقة التعديل
        static::updated(function (Employee $employee): void {
            if ($employee->wasChanged('status') && ! $employee->isActive()) {
                $employee->user?->endSessions();
            }
        });
        static::deleted(fn (Employee $employee) => $employee->user?->endSessions());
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

    /**
     * The mail accounts this employee is responsible for (their own and shared ones).
     */
    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class, 'employee_id')->orderBy('type')->orderBy('id');
    }

    /**
     * Where an invitation goes when the admin gives no address: the first personal mail account.
     */
    public function defaultInviteEmail(): ?string
    {
        return $this->accounts()->where('type', AccountType::PERSONAL)->value('email');
    }

    public function socialLinks(): HasMany
    {
        return $this->hasMany(SocialLink::class, 'employee_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * The changes the employee asked for at /me, newest first.
     */
    public function profileRequests(): HasMany
    {
        return $this->hasMany(ProfileRequest::class, 'employee_id')->latest('id');
    }

    /**
     * Replaces the links with these, in the order given.
     *
     * @param  list<array{platform: int, url: string}>  $links
     */
    public function replaceSocialLinks(array $links): void
    {
        // One by one: the Signature module hears of each, and draws the signature without it.
        $this->socialLinks()->get()->each->delete();

        foreach (array_values($links) as $index => $link) {
            $this->socialLinks()->create([
                'platform' => $link['platform'],
                'url' => $link['url'],
                'sort_order' => $index,
            ]);
        }

        $this->unsetRelation('socialLinks');
    }

    /**
     * The self-editable fields as they are now, the photo aside.
     *
     * @return array{work_phone: ?string, mobile_phone: ?string, extension: ?string, social_links: list<array{platform: int, url: string}>}
     */
    public function selfEditableValues(): array
    {
        return [
            'work_phone' => $this->work_phone,
            'mobile_phone' => $this->mobile_phone,
            'extension' => $this->extension,
            'social_links' => $this->socialLinks
                ->map(fn (SocialLink $link) => ['platform' => $link->platform->value, 'url' => $link->url])
                ->values()
                ->all(),
        ];
    }

    /**
     * What the employee sends from /me. The company decides: the changes wait for a reviewer
     * (PENDING) or are applied at once (APPROVED). Null when nothing differs from the record. A
     * new submission takes the place of the one still waiting, as a new row, so a reviewer never
     * approves values they have not seen; a photo that waits goes along unless it is taken back
     * (`remove_photo`). Keys that are not self-editable are ignored; a missing key changes nothing.
     *
     * @param  array<string, mixed>  $data  validated by Http\Requests\Me\ProfileRequest
     */
    public function submitProfile(array $data, ?UploadedFile $photo = null): ?ProfileRequestStatus
    {
        return DB::transaction(function () use ($data, $photo): ?ProfileRequestStatus {
            $employee = static::withoutCompanyScope()->lockForUpdate()->findOrFail($this->id);
            $waiting = $employee->profileRequests()->where('status', ProfileRequestStatus::PENDING)->first();

            if ($photo === null && ! ($data['remove_photo'] ?? false)) {
                $photo = $waiting?->getFirstMedia('photo');
            }

            $changes = $employee->profileChanges($data, $photo !== null);

            if ($changes === []) {
                $waiting?->delete();

                return null;
            }

            if (! $employee->company->profile_approval_required) {
                $employee->applyProfileChanges($changes, $photo);
                $waiting?->delete();

                return ProfileRequestStatus::APPROVED;
            }

            $request = $employee->profileRequests()->create([
                'company_id' => $employee->company_id,
                'changes' => $changes,
            ]);

            if ($photo instanceof Media) {
                $photo->move($request, 'photo');
            } elseif ($photo !== null) {
                $request->addPhoto($photo);
            }

            $waiting?->delete();

            return ProfileRequestStatus::PENDING;
        });
    }

    /**
     * Puts profile changes on the record: the self-editable fields named in $changes, no others.
     * The phones are audited with the model; links and photo, which are not its columns, in an
     * entry of their own.
     *
     * @param  array<string, array{old: mixed, new: mixed}>  $changes
     */
    public function applyProfileChanges(array $changes, UploadedFile|Media|null $photo = null): void
    {
        $old = [...$this->selfEditableValues(), 'photo' => $this->hasMedia('photo')];
        $new = array_map(fn (array $change) => $change['new'], Arr::only($changes, self::SELF_EDITABLE));

        $this->update(Arr::except($new, ['social_links', 'photo']));

        if (isset($new['social_links'])) {
            $this->replaceSocialLinks($new['social_links']);
        }

        if ($photo instanceof Media) {
            $photo->move($this, 'photo');
        } elseif ($photo !== null) {
            $this->addPhoto($photo);
        }

        $logged = Arr::only($new, ['social_links', 'photo']);

        if ($logged !== []) {
            activity(class_basename($this))
                ->performedOn($this)
                ->causedBy(auth()->user())
                ->event('updated')
                ->withChanges(['old' => array_intersect_key($old, $logged), 'attributes' => $logged])
                ->log('The links or photo of this employee were changed from the employee area');
        }
    }

    /**
     * Old and new of every self-editable field that differs from the record.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, array{old: mixed, new: mixed}>
     */
    private function profileChanges(array $data, bool $newPhoto): array
    {
        $changes = [];

        foreach ($this->selfEditableValues() as $field => $old) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $new = $field === 'social_links'
                ? array_map(fn (array $link) => ['platform' => (int) $link['platform'], 'url' => $link['url']], array_values($data[$field] ?? []))
                : (blank($data[$field]) ? null : $data[$field]);

            if ($new !== $old) {
                $changes[$field] = ['old' => $old, 'new' => $new];
            }
        }

        if ($newPhoto) {
            $changes['photo'] = ['old' => $this->hasMedia('photo'), 'new' => true];
        }

        return $changes;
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
     * Gives the employee a sign-in to their own area (/me) and e-mails them an invitation with a
     * link to choose a password (EmployeeInvitation, in the account's language). The account is found by e-mail or created: role
     * Employee, active, a random password nobody knows, the employee's company. An existing account
     * is used only when it is an active employee's whose every company the inviter reaches: it is
     * never switched on, given another role or taken from another company. Inviting again sends a
     * new link. Audited on the account (`invited`).
     */
    public function invite(string $email): User
    {
        $email = Str::lower(trim($email));

        if (! $this->isActive()) {
            throw ValidationException::withMessages(['email' => __('This employee is not active. Set their status to active first.')]);
        }

        if (! $this->company?->isActive()) {
            throw ValidationException::withMessages(['email' => __('The company of this employee is suspended. Activate it first.')]);
        }

        $link = function () use ($email): User {
            $user = User::query()->where('email', $email)->first();
            $linked = $this->user_id === null ? null : User::query()->find($this->user_id);

            if ($linked !== null && $linked->id !== $user?->id) {
                throw ValidationException::withMessages(['email' => __('This employee already has an account with :email.', ['email' => $linked->email])]);
            }

            if ($user !== null) {
                $this->ensureInvitable($user);
            }

            $other = $user === null ? null : static::withoutCompanyScope()->withTrashed()->where('user_id', $user->id)->whereKeyNot($this->id)->first();

            if ($other !== null) {
                throw ValidationException::withMessages(['email' => $other->trashed() && $other->company_id === $this->company_id
                    ? __('This e-mail belongs to a deleted employee. Restore them from the employees list, or use another e-mail.')
                    : __('This e-mail is already used by another employee.')]);
            }

            if ($user === null) {
                $user = User::create([
                    'name' => $this->fullName(),
                    'email' => $email,
                    'password' => Str::password(64),
                    'status' => UserStatus::ACTIVE,
                    // لغة المنصة لا لغة المدير الذي يرسل الدعوة
                    'locale' => Locales::default(),
                ]);
                // يثبت امتلاكه للبريد حين يفتح رابط اختيار كلمة المرور
                $user->forceFill(['email_verified_at' => now()])->save();
                $user->setRole(Role::findByName(UserRole::EMPLOYEE->value, 'web'));
            }

            $user->companies()->syncWithoutDetaching([$this->company_id]);
            $user->forgetCompanyIds();

            $this->forceFill(['user_id' => $user->id])->save();

            activity(class_basename($user))
                ->performedOn($user)
                ->causedBy(auth()->user())
                ->event('invited')
                ->withProperties(['employee_id' => $this->id])
                ->log('This account was invited to the employee area');

            return $user;
        };

        try {
            $user = DB::transaction($link);
        } catch (UniqueConstraintViolationException) {
            // طلب آخر استخدم البريد نفسه بين الفحص والحفظ
            throw ValidationException::withMessages(['email' => __('This e-mail is already used by another employee.')]);
        }

        $user->notify((new EmployeeInvitation($this, Password::broker('invitations')->createToken($user)))->locale($user->locale));

        return $user;
    }

    /**
     * Whether an existing account may become (or stay) this employee's. One that belongs to a
     * company the inviter does not reach gets a neutral answer: it does not say where it belongs.
     */
    private function ensureInvitable(User $user): void
    {
        $actor = auth()->user();
        $foreign = $actor instanceof User
            ? $user->belongsOutsideReachOf($actor)
            : array_diff($user->companyIds(), [$this->company_id]) !== [];

        $message = match (true) {
            $foreign => __('This e-mail cannot be used for this employee. Use another one.'),
            $user->isStaff() => __('This e-mail belongs to an admin account. Use the employee\'s own e-mail.'),
            ! $user->hasRole(UserRole::EMPLOYEE->value) => __('This e-mail cannot be used for this employee. Use another one.'),
            ! $user->isActive() => __('This account is inactive. Activate it from the Users page, then send the invitation.'),
            default => null,
        };

        if ($message !== null) {
            throw ValidationException::withMessages(['email' => $message]);
        }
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
     * A link to the photo or one of its sizes (`original`, `avatar`, `signature`, `thumb`), signed
     * and short-lived, or null without a photo. Mail recipients use signaturePhotoUrl() instead.
     */
    public function photoUrl(string $conversion = 'avatar'): ?string
    {
        $media = $this->getFirstMedia('photo');

        if (! $media instanceof Media) {
            return null;
        }

        $parameters = ['uuid' => $media->uuid, 'conversion' => $conversion];

        // يبقى الرابط نفسه داخل الساعة الواحدة فيستفيد المتصفح من النسخة المخزنة
        return URL::temporarySignedRoute('employee-photos.show', now()->startOfHour()->addHours(2), $parameters, absolute: false);
    }

    /**
     * The photo's address inside signatures: the same one for good, whatever the photo is later.
     * Null without a photo.
     *
     * @param  'round'|'square'  $shape
     */
    public function signaturePhotoUrl(string $shape): ?string
    {
        return $this->hasMedia('photo') ? $this->signatureImageUrl('photo', ['shape' => $shape]) : null;
    }

    /**
     * The file behind signaturePhotoUrl(), made the first time it is asked for, or null when there
     * is no photo.
     *
     * @param  'round'|'square'  $shape
     */
    public function signaturePhotoPath(string $shape): ?string
    {
        $media = $this->getFirstMedia('photo');

        if ($media === null || ! is_file($media->getPath())) {
            return null;
        }

        $path = self::signaturePhotoFile($media, $shape);

        if (! is_file($path)) {
            ImageService::portrait($media->getPath(), $path, self::PHOTO_CONVERSIONS['signature'], round: $shape === 'round');
        }

        return $path;
    }

    /**
     * Where a photo's signature image is kept: beside its other sizes. A new photo is a new folder,
     * and the Signature module deletes the file with the photo.
     */
    public static function signaturePhotoFile(Media $media, string $shape): string
    {
        return dirname($media->getPath('signature')).'/signature-'.$shape.'.png';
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
