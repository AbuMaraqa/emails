<?php

namespace Modules\Employee\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DepartmentTranslation extends Model
{
    use HasFactory;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable(config('employee.table_prefix') . 'department_translations');
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'department_id',
        'locale',
        'name',
    ];
}
