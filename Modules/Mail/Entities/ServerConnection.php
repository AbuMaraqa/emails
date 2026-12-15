<?php

namespace Modules\Mail\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Entities\User;
use Modules\Mail\Enums\ConnectionStatus;
use Modules\Mail\Enums\MailProvider;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A mail server the platform talks to (today: one FastPanel). Global: a Super Admin's only.
 * The credentials are stored encrypted and never leave the server: not in arrays, JSON or the
 * audit log.
 */
class ServerConnection extends Model
{
    use HasFactory;
    use SoftDeletes;
    use LogsActivity;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable(config('mail.table_prefix') . 'server_connections');
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'name',
        'provider',
        'base_url',
        'credentials',
        'status',
        'last_checked_at',
        'last_error',
        'created_by',
    ];

    /**
     * Defaults as in the migration, so a new model knows them before it is saved.
     */
    protected $attributes = [
        'provider' => 0,
        'status' => 0,
    ];

    protected $hidden = [
        'credentials',
    ];

    protected $casts = [
        'provider' => MailProvider::class,
        'status' => ConnectionStatus::class,
        'credentials' => 'encrypted:array',
        'last_checked_at' => 'datetime',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(array_values(array_diff($this->getFillable(), $this->getHidden()))) // بيانات الدخول لا تُسجَّل أبداً
            ->logOnlyDirty() // تسجيل الحقول المُعدّلة فقط
            ->dontLogEmptyChanges() // عدم حفظ سجلات فارغة
            ->setDescriptionForEvent(fn (string $eventName) => "This model has been {$eventName} and value ")
            ->useLogName(class_basename($this));
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class, 'server_connection_id');
    }
}
