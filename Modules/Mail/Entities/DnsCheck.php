<?php

namespace Modules\Mail\Entities;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One read-only DNS check of a domain (DnsCheckService). Its company is the domain's: it is read
 * through its domain, never on its own. Kept 90 days (`model:prune`, scheduled daily).
 */
class DnsCheck extends Model
{
    use HasFactory;
    use Prunable;

    /** How long the history is kept. */
    public const KEEP_DAYS = 90;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable(config('mail.table_prefix') . 'dns_checks');
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'domain_id',
        'mx_ok',
        'spf_ok',
        'dkim_ok',
        'dmarc_ok',
        'connect_ok',
        'result',
        'checked_at',
    ];

    protected $casts = [
        'mx_ok' => 'boolean',
        'spf_ok' => 'boolean',
        'dkim_ok' => 'boolean',
        'dmarc_ok' => 'boolean',
        'connect_ok' => 'boolean',
        'result' => 'array',
        'checked_at' => 'datetime',
    ];

    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class, 'domain_id');
    }

    /**
     * Checks older than 90 days.
     */
    public function prunable(): Builder
    {
        return static::query()->where('checked_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
