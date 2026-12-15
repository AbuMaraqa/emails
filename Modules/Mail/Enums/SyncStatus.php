<?php

namespace Modules\Mail\Enums;

enum SyncStatus: int
{
    case SUCCESS = 1;
    case FAILED = 2;
    case UNSUPPORTED = 3;
    case SKIPPED = 4;

    public function getLabel(): ?string
    {
        return match ($this) {
            self::SUCCESS => __('Done'),
            self::FAILED => __('Failed'),
            self::UNSUPPORTED => __('Not supported'),
            self::SKIPPED => __('Skipped'),
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::SUCCESS => 'success',
            self::FAILED => 'danger',
            self::UNSUPPORTED => 'warning',
            self::SKIPPED => 'gray',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->getLabel()])
            ->toArray();
    }
}
