<?php

namespace Modules\Mail\Enums;

enum DomainStatus: int
{
    case PENDING = 0;
    case VERIFIED = 1;
    case PROBLEM = 2;
    case INACTIVE = 3;

    public function getLabel(): ?string
    {
        return match ($this) {
            self::PENDING => __('Waiting for a check'),
            self::VERIFIED => __('Verified'),
            self::PROBLEM => __('Needs attention'),
            self::INACTIVE => __('Inactive'),
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::PENDING => 'gray',
            self::VERIFIED => 'success',
            self::PROBLEM => 'danger',
            self::INACTIVE => 'warning',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->getLabel()])
            ->toArray();
    }
}
