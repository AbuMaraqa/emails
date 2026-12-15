<?php

namespace Modules\Employee\Entities;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Entities\User;
use Modules\Core\Traits\BelongsToCompany;
use Modules\Employee\Enums\DepartmentStatus;
use Modules\Signature\Traits\HasSignatureTemplate;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A department of one company (Sales, IT). Its name is kept in every language.
 */
class Department extends Model implements TranslatableContract
{
    use HasFactory;
    use Translatable;
    use SoftDeletes;
    use LogsActivity;
    use BelongsToCompany;
    use HasSignatureTemplate;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable(config('employee.table_prefix') . 'departments');
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'company_id',
        'status',
        'sort_order',
        'signature_template_id',
        'created_by',
    ];

    /**
     * Defaults as in the migration, so a new model knows them before it is saved.
     */
    protected $attributes = [
        'status' => 1,
        'sort_order' => 0,
    ];

    protected $casts = [
        'status' => DepartmentStatus::class,
        'sort_order' => 'integer',
    ];

    public $translatedAttributes = [
        'name',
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

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The department's employees. Like every tenant relation it goes through the current-company
     * scope: checks that must see them all use withoutCompanyScope().
     */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'department_id');
    }

    public function isActive(): bool
    {
        return $this->status === DepartmentStatus::ACTIVE;
    }
}
