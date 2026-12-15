<?php

namespace Modules\Signature\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Mail\Entities\Account;

/**
 * The finished signature of one mail account in one language: what is copied, and what Roundcube
 * reads (`hash` tells it whether anything changed). Written by the RenderSignatures job only, but
 * for what Roundcube was given last (`roundcube_hash`) and when: RoundcubeIdentityService writes
 * those. Its company is the account's: it is only ever reached through the account.
 */
class Signature extends Model
{
    use HasFactory;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable(config('signature.table_prefix') . 'signatures');
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'account_id',
        'template_version_id',
        'locale',
        'html',
        'hash',
        'rendered_at',
        'roundcube_hash',
        'roundcube_synced_at',
    ];

    protected $casts = [
        'rendered_at' => 'datetime',
        'roundcube_synced_at' => 'datetime',
    ];

    /**
     * Whether Roundcube was given the signature as it is now.
     */
    public function isDelivered(): bool
    {
        return $this->roundcube_hash === $this->hash;
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(TemplateVersion::class, 'template_version_id');
    }
}
