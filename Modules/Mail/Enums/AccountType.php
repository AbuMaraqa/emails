<?php

namespace Modules\Mail\Enums;

enum AccountType: int
{
    case PERSONAL = 1;
    case SHARED = 2;
    case ALIAS = 3;

    public function getLabel(): ?string
    {
        return match ($this) {
            self::PERSONAL => __('Personal'),
            self::SHARED => __('Shared'),
            self::ALIAS => __('Alias'),
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::PERSONAL => 'primary',
            self::SHARED => 'info',
            self::ALIAS => 'gray',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->getLabel()])
            ->toArray();
    }
}
