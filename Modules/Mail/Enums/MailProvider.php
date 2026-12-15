<?php

namespace Modules\Mail\Enums;

enum MailProvider: int
{
    case MANUAL = 0;
    case FASTPANEL = 1;

    public function getLabel(): ?string
    {
        return match ($this) {
            self::MANUAL => __('Manual (no server API)'),
            self::FASTPANEL => __('FastPanel'),
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::MANUAL => 'gray',
            self::FASTPANEL => 'primary',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->getLabel()])
            ->toArray();
    }
}
