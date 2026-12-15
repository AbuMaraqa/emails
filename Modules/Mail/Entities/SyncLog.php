<?php

namespace Modules\Mail\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Entities\User;
use Modules\Mail\Enums\SyncDirection;
use Modules\Mail\Enums\SyncStatus;
use Modules\Mail\Support\ProviderResult;

/**
 * One call to the mail server and what it answered, or one delivery to Roundcube. Its company is the account's (none for a
 * server-wide run): it is read through its account, never on its own. The context never holds a
 * password or any other secret.
 */
class SyncLog extends Model
{
    use HasFactory;

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->setTable(config('mail.table_prefix') . 'sync_logs');
    }

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'company_id',
        'server_connection_id',
        'account_id',
        'direction',
        'operation',
        'status',
        'message',
        'context',
        'attempts',
        'created_by',
    ];

    protected $casts = [
        'direction' => SyncDirection::class,
        'status' => SyncStatus::class,
        'context' => 'array',
        'attempts' => 'integer',
    ];

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function serverConnection(): BelongsTo
    {
        return $this->belongsTo(ServerConnection::class, 'server_connection_id');
    }

    /**
     * Writes what the server answered to an operation on $account, sent by $user (nobody when
     * Roundcube asked).
     */
    public static function record(Account $account, string $operation, ProviderResult $result, ?User $user, SyncDirection $direction = SyncDirection::FASTPANEL_PUSH): self
    {
        return static::create([
            'company_id' => $account->company_id,
            'server_connection_id' => $account->domain?->server_connection_id,
            'account_id' => $account->id,
            'direction' => $direction,
            'operation' => $operation,
            'status' => match (true) {
                $result->isSuccess() => SyncStatus::SUCCESS,
                $result->isUnsupported() => SyncStatus::UNSUPPORTED,
                default => SyncStatus::FAILED,
            },
            'message' => $result->message,
            'context' => ['email' => $account->email],
            'attempts' => 1,
            'created_by' => $user?->id,
        ]);
    }
}
