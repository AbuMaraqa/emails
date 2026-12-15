<?php

namespace Modules\Mail\Enums;

enum AccountStatus: int
{
    case PENDING = 0;
    case ACTIVE = 1;
    case SUSPENDED = 2;
    case DELETED_ON_SERVER = 9;

    public function getLabel(): ?string
    {
        return match ($this) {
            self::PENDING => __('Pending'),
            self::ACTIVE => __('Active'),
            self::SUSPENDED => __('Suspended'),
            self::DELETED_ON_SERVER => __('Deleted on the server'),
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::PENDING => 'gray',
            self::ACTIVE => 'success',
            self::SUSPENDED => 'warning',
            self::DELETED_ON_SERVER => 'danger',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->getLabel()])
            ->toArray();
    }
}
