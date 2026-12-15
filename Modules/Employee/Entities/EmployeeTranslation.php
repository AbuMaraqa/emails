<?php

namespace Modules\Employee\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EmployeeTranslation extends Model
{
    use HasFactory;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable(config('employee.table_prefix') . 'employee_translations');
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'employee_id',
        'locale',
        'first_name',
        'last_name',
        'job_title',
        'work_location',
    ];
}
