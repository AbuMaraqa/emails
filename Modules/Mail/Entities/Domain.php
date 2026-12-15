<?php

namespace Modules\Mail\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Entities\User;
use Modules\Core\Traits\BelongsToCompany;
use Modules\Mail\Enums\DomainStatus;
use Modules\Signature\Traits\HasSignatureTemplate;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A mail domain of one company (`mazayaco.ps`). Only a Super Admin adds, moves or deletes one;
 * the company's admins see it and run its DNS checks.
 */
class Domain extends Model
{
    use HasFactory;
    use SoftDeletes;
    use LogsActivity;
    use BelongsToCompany;
    use HasSignatureTemplate;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable(config('mail.table_prefix') . 'domains');
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'company_id',
        'server_connection_id',
        'name',
        'dkim_selector',
        'status',
        'verified_at',
        'last_checked_at',
        'signature_template_id',
        'created_by',
    ];

    /**
     * Defaults as in the migration, so a new model knows them before it is saved.
     */
    protected $attributes = [
        'status' => 0,
    ];

    protected $casts = [
        'status' => DomainStatus::class,
        'verified_at' => 'datetime',
        'last_checked_at' => 'datetime',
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

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function serverConnection(): BelongsTo
    {
        return $this->belongsTo(ServerConnection::class, 'server_connection_id');
    }

    /**
     * The read-only DNS checks, kept 90 days.
     */
    public function dnsChecks(): HasMany
    {
        return $this->hasMany(DnsCheck::class, 'domain_id');
    }

    public function latestDnsCheck(): HasOne
    {
        return $this->hasOne(DnsCheck::class, 'domain_id')->latestOfMany();
    }

    public function isActive(): bool
    {
        return $this->status !== DomainStatus::INACTIVE;
    }
}
