<?php

namespace Modules\Mail\Enums;

enum ConnectionStatus: int
{
    case UNKNOWN = 0;
    case OK = 1;
    case FAILING = 2;

    public function getLabel(): ?string
    {
        return match ($this) {
            self::UNKNOWN => __('Not checked yet'),
            self::OK => __('Working'),
            self::FAILING => __('Failing'),
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::UNKNOWN => 'gray',
            self::OK => 'success',
            self::FAILING => 'danger',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->getLabel()])
            ->toArray();
    }
}
