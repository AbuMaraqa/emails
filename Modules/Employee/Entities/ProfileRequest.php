<?php

namespace Modules\Employee\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Core\Entities\User;
use Modules\Core\Services\ImageService;
use Modules\Core\Traits\BelongsToCompany;
use Modules\Employee\Enums\ProfileRequestStatus;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * What an employee asked to change in their own profile, waiting for a reviewer of the company
 * (Employee::submitProfile makes it). The employee's record changes only on approval. An employee
 * has one waiting request at most.
 *
 * `changes` holds field => ['old' => ..., 'new' => ...] for Employee::SELF_EDITABLE fields only.
 * Read it with getAttribute('changes') inside a model: `$this->changes` is Eloquent's own property.
 */
class ProfileRequest extends Model implements HasMedia
{
    use HasFactory;
    use InteractsWithMedia;
    use LogsActivity;
    use BelongsToCompany;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable(config('employee.table_prefix') . 'profile_requests');
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'company_id',
        'employee_id',
        'changes',
        'status',
        'reviewed_by',
        'reviewed_at',
        'review_note',
    ];

    /**
     * Defaults as in the migration, so a new model knows them before it is saved.
     */
    protected $attributes = [
        'status' => 0,
    ];

    protected $casts = [
        'changes' => 'array',
        'status' => ProfileRequestStatus::class,
        'reviewed_at' => 'datetime',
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

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === ProfileRequestStatus::PENDING;
    }

    /**
     * Puts the changes on the employee's record, the proposed photo included.
     */
    public function approve(User $reviewer): void
    {
        $this->review($reviewer, ProfileRequestStatus::APPROVED);
    }

    /**
     * Nothing changes on the employee's record; the employee reads the note at /me.
     */
    public function reject(User $reviewer, ?string $note = null): void
    {
        $this->review($reviewer, ProfileRequestStatus::REJECTED, $note);
    }

    /**
     * A request is reviewed once. Both rows are locked, the employee first as in
     * Employee::submitProfile, so two reviewers, or a reviewer and a new submission, take turns.
     */
    private function review(User $reviewer, ProfileRequestStatus $status, ?string $note = null): void
    {
        DB::transaction(function () use ($reviewer, $status, $note): void {
            $employee = Employee::withoutCompanyScope()->lockForUpdate()->find($this->employee_id);
            $request = static::withoutCompanyScope()->lockForUpdate()->find($this->id);

            if (! $employee instanceof Employee) {
                throw ValidationException::withMessages(['request' => __('This employee was deleted.')]);
            }

            if (! $request?->isPending()) {
                throw ValidationException::withMessages(['request' => __('This request was already reviewed or replaced by a newer one.')]);
            }

            if ($status === ProfileRequestStatus::APPROVED) {
                $employee->applyProfileChanges($request->getAttribute('changes'), $request->getFirstMedia('photo'));
            }

            $request->update([
                'status' => $status,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ]);
        });

        $this->refresh();
    }

    /**
     * The proposed photo, re-encoded like the employee's own: no metadata survives.
     */
    public function addPhoto(UploadedFile $file): void
    {
        $path = ImageService::reencode($file->getRealPath(), 'jpg', 1200);

        $this->addMedia($path)
            ->usingFileName(Str::random(20).'.jpg')
            ->toMediaCollection('photo');
    }

    /**
     * A signed link to the proposed photo, good for half an hour, or null without one.
     */
    public function photoUrl(): ?string
    {
        $media = $this->getFirstMedia('photo');

        return $media === null
            ? null
            : URL::temporarySignedRoute('profile-request-photos.show', now()->addMinutes(30), ['uuid' => $media->uuid], absolute: false);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photo')
            ->singleFile()
            ->useDisk('media-private')
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }
}
