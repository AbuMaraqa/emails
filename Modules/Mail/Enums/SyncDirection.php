<?php

namespace Modules\Mail\Enums;

enum SyncDirection: int
{
    case FASTPANEL_PULL = 1;
    case FASTPANEL_PUSH = 2;
    case ROUNDCUBE_PULL = 3;

    public function getLabel(): ?string
    {
        return match ($this) {
            self::FASTPANEL_PULL => __('Read from the mail server'),
            self::FASTPANEL_PUSH => __('Sent to the mail server'),
            self::ROUNDCUBE_PULL => __('Read by Roundcube'),
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::FASTPANEL_PULL => 'info',
            self::FASTPANEL_PUSH => 'primary',
            self::ROUNDCUBE_PULL => 'gray',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->getLabel()])
            ->toArray();
    }
}
