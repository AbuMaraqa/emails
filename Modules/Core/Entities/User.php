<?php

namespace Modules\Core\Entities;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Modules\Company\Entities\Company;
use Modules\Core\Enums\UserRole;
use Modules\Core\Enums\UserStatus;
use Modules\Core\Services\ImageService;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements HasMedia
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasRoles;
    use InteractsWithMedia;
    use LogsActivity;
    use Notifiable;
    use TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'status',
        'locale',
    ];

    /**
     * companyIds(), read once per request (the model lives for one request).
     *
     * @var list<int>|null
     */
    protected ?array $companyIdsCache = null;

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
        ];
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'status', 'locale']) // ليس كل fillable: كلمة المرور منها
            ->logOnlyDirty() // تسجيل الحقول المُعدّلة فقط
            ->dontLogEmptyChanges() // عدم حفظ سجلات فارغة
            ->setDescriptionForEvent(fn (string $eventName) => "This model has been {$eventName} and value ")
            ->useLogName(class_basename($this));
    }

    /**
     * The companies this account may manage. A Super Admin needs none: they reach every company.
     */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, config('company.table_prefix') . 'company_user')->withTimestamps();
    }

    /**
     * The ids of companies(), read once per request.
     *
     * @return list<int>
     */
    public function companyIds(): array
    {
        // بلا نطاق Company: هذا النطاق نفسه يقرأ companyIds()
        return $this->companyIdsCache ??= $this->companies()
            ->withoutGlobalScope('allowed')
            ->pluck(config('company.table_prefix') . 'companies.id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * After the account's companies change, companyIds() reads them again.
     */
    public function forgetCompanyIds(): void
    {
        $this->companyIdsCache = null;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(UserRole::SUPER_ADMIN->value);
    }

    /**
     * Staff open the admin panel: anyone with a role other than Employee, custom roles included.
     */
    public function isStaff(): bool
    {
        return $this->getRoleNames()->contains(fn (string $name) => $name !== UserRole::EMPLOYEE->value);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::ACTIVE;
    }

    /**
     * Whether this account is the platform's only active Super Admin: it must keep that role,
     * stay active and never be deleted.
     */
    public function isLastActiveSuperAdmin(): bool
    {
        return $this->isSuperAdmin()
            && $this->isActive()
            && static::role(UserRole::SUPER_ADMIN->value)->where('status', UserStatus::ACTIVE)->whereKeyNot($this->id)->doesntExist();
    }

    /**
     * The account's one role. A change is audited, old role → new role, with who made it.
     */
    public function setRole(Role $role): void
    {
        $old = $this->roles()->value('name');

        $this->syncRoles([$role]);

        if ($old === $role->name) {
            return;
        }

        activity(class_basename($this))
            ->performedOn($this)
            ->causedBy(auth()->user())
            ->event('role-changed')
            ->withChanges(['old' => ['role' => $old], 'attributes' => ['role' => $role->name]])
            ->withProperties(['old_role' => $old, 'new_role' => $role->name])
            ->log('The role of this account was changed');
    }

    /**
     * Signs the account out everywhere: its rows in the session table are deleted (all but
     * $exceptSessionId, the one it is used from) and "remember me" cookies stop working.
     */
    public function endSessions(?string $exceptSessionId = null): void
    {
        DB::transaction(function () use ($exceptSessionId): void {
            $this->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

            DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $this->id)
                ->when($exceptSessionId !== null, fn ($query) => $query->where('id', '!=', $exceptSessionId))
                ->delete();
        });
    }

    /**
     * A new password set by an admin. The account's open sessions and "remember me" end with it:
     * the old password opens nothing any more.
     */
    public function resetPassword(#[\SensitiveParameter] string $password): void
    {
        DB::transaction(function () use ($password): void {
            $this->forceFill(['password' => $password])->saveQuietly();
            $this->endSessions();
        });

        activity(class_basename($this))
            ->performedOn($this)
            ->causedBy(auth()->user())
            ->event('password-reset')
            ->log('The password of this account was changed by an admin');
    }

    /**
     * A new password chosen by the user. Their other sessions and "remember me" end with it; the
     * session they changed it from stays open.
     */
    public function changePassword(#[\SensitiveParameter] string $password, string $currentSessionId): void
    {
        DB::transaction(function () use ($password, $currentSessionId): void {
            $this->forceFill(['password' => $password])->saveQuietly();
            $this->endSessions($currentSessionId);
        });

        activity(class_basename($this))
            ->performedOn($this)
            ->causedBy($this)
            ->event('password-changed')
            ->log('The password of this account was changed by its owner');
    }

    /**
     * The avatar, decoded and encoded again by ImageService: a WebP of at most 512px with none of
     * the upload's metadata. Replaces the previous one.
     */
    public function addAvatar(UploadedFile $file): void
    {
        $path = ImageService::reencode($file->getRealPath(), 'webp', 512);

        $this->addMedia($path)
            ->usingFileName(Str::random(20).'.webp')
            ->toMediaCollection('avatar');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('avatar')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function getAvatarUrlAttribute(): string
    {
        return $this->getFirstMediaUrl('avatar') ?: $this->defaultAvatar();
    }

    /**
     * The first letter of the name as an inline SVG: no image is generated or stored.
     */
    protected function defaultAvatar(): string
    {
        $name = $this->name ?: ($this->email ? explode('@', $this->email)[0] : 'U');
        $initial = htmlspecialchars(mb_strtoupper(mb_substr(trim($name), 0, 1)), ENT_XML1);

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40"><rect width="40" height="40" fill="#e5e7eb"/>'
            .'<text x="20" y="26" font-family="sans-serif" font-size="18" text-anchor="middle" fill="#374151">'.$initial.'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
