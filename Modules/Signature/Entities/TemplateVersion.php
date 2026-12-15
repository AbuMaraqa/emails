<?php

namespace Modules\Signature\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Modules\Core\Entities\User;

/**
 * What a template was when it was published: its layout and settings, never changed afterwards. Going
 * back to an older one publishes a copy of it (Template::rollback). Its company is the template's:
 * it is only ever reached through it.
 */
class TemplateVersion extends Model
{
    use HasFactory;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable(config('signature.table_prefix') . 'template_versions');
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'template_id',
        'version',
        'layout',
        'settings',
        'published_at',
        'published_by',
    ];

    protected $casts = [
        'version' => 'integer',
        'settings' => 'array',
        'published_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A published version never changes: publish a new one.'));
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class, 'template_id');
    }

    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
