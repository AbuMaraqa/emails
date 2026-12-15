<?php

namespace Modules\Company\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CompanyTranslation extends Model
{
    use HasFactory;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable(config('company.table_prefix') . 'company_translations');
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'company_id',
        'locale',
        'name',
        'legal_name',
        'address',
        'description',
    ];
}
