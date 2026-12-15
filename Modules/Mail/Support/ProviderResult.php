<?php

namespace Modules\Mail\Support;

/**
 * What a mail server provider answered: success (with its data), failed (with why) or
 * unsupported (this server cannot do it). Never holds a password.
 */
final class ProviderResult
{
    public const SUCCESS = 'success';

    public const FAILED = 'failed';

    public const UNSUPPORTED = 'unsupported';

    /**
     * @param  array<string, mixed>  $data
     */
    private function __construct(
        public readonly string $status,
        public readonly ?string $message = null,
        public readonly array $data = [],
        public readonly ?string $operation = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function success(array $data = []): self
    {
        return new self(self::SUCCESS, data: $data);
    }

    public static function failed(string $message): self
    {
        return new self(self::FAILED, $message);
    }

    /**
     * The server has no way to do $operation (a provider method name, e.g. `suspendMailbox`).
     */
    public static function unsupported(string $operation): self
    {
        return new self(self::UNSUPPORTED, 'This mail server does not support this action yet.', operation: $operation);
    }

    public function isSuccess(): bool
    {
        return $this->status === self::SUCCESS;
    }

    public function isFailed(): bool
    {
        return $this->status === self::FAILED;
    }

    public function isUnsupported(): bool
    {
        return $this->status === self::UNSUPPORTED;
    }
}
