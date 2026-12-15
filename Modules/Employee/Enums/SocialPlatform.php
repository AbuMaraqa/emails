<?php

namespace Modules\Employee\Enums;

enum SocialPlatform: int
{
    case LINKEDIN = 1;
    case X = 2;
    case FACEBOOK = 3;
    case INSTAGRAM = 4;
    case WHATSAPP = 5;
    case OTHER = 9;

    public function getLabel(): ?string
    {
        return match ($this) {
            self::LINKEDIN => __('LinkedIn'),
            self::X => __('X (Twitter)'),
            self::FACEBOOK => __('Facebook'),
            self::INSTAGRAM => __('Instagram'),
            self::WHATSAPP => __('WhatsApp'),
            self::OTHER => __('Other link'),
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::LINKEDIN => 'info',
            self::X => 'gray',
            self::FACEBOOK => 'primary',
            self::INSTAGRAM => 'danger',
            self::WHATSAPP => 'success',
            self::OTHER => 'gray',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->getLabel()])
            ->toArray();
    }
}
