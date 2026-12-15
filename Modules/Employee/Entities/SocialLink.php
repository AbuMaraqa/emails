<?php

namespace Modules\Employee\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Employee\Enums\SocialPlatform;

/**
 * One of an employee's links (LinkedIn, WhatsApp, ...), always an https:// address. Its company is
 * the employee's: it is only ever reached through the employee.
 */
class SocialLink extends Model
{
    use HasFactory;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable(config('employee.table_prefix') . 'social_links');
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'employee_id',
        'platform',
        'url',
        'sort_order',
    ];

    protected $casts = [
        'platform' => SocialPlatform::class,
        'sort_order' => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
