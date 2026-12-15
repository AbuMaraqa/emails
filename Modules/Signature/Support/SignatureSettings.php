<?php

namespace Modules\Signature\Support;

use Illuminate\Support\Str;
use Modules\Company\Entities\Company;

/**
 * How a template looks, read from its saved settings (the draft's or a version's). Anything missing
 * or not understood takes its default, so an old version is always drawn. A colour left empty is
 * the company's own, at the time of drawing: a shared template suits each company.
 */
final readonly class SignatureSettings
{
    public const DEFAULT_TEXT_COLOR = '#171B26';

    /** What a template may show or hide, in the order the form lists them. */
    public const FIELDS = ['photo', 'logo', 'job_title', 'department', 'work_phone', 'extension', 'mobile_phone', 'whatsapp', 'email', 'website', 'address', 'social'];

    public const PHOTO_SHAPES = ['round', 'square'];

    /** The size of the name, in pixels. */
    public const NAME_SIZES = ['small' => 15, 'normal' => 17, 'large' => 20];

    public const MAX_SLOGAN = 200;

    public const MAX_DISCLAIMER = 600;

    /**
     * @param  array<string, bool>  $show  FIELDS => shown
     * @param  'round'|'square'  $photoShape
     * @param  'small'|'normal'|'large'  $nameSize
     * @param  array<string, string>  $slogan  locale => text
     * @param  array<string, string>  $disclaimer  locale => text
     */
    private function __construct(
        public string $primaryColor,
        public string $secondaryColor,
        public string $textColor,
        public array $show,
        public string $photoShape,
        public string $nameSize,
        public array $slogan,
        public array $disclaimer,
        public bool $secondaryName,
    ) {}

    /**
     * @param  array<string, mixed>  $settings
     */
    public static function fromArray(array $settings, Company $company): self
    {
        $settings = self::normalize($settings);

        return new self(
            primaryColor: $settings['primary_color'] ?? $company->primary_color,
            secondaryColor: $settings['secondary_color'] ?? $company->secondary_color,
            textColor: $settings['text_color'],
            show: $settings['show'],
            photoShape: $settings['photo_shape'],
            nameSize: $settings['name_size'],
            slogan: $settings['slogan'],
            disclaimer: $settings['disclaimer'],
            secondaryName: $settings['secondary_name'],
        );
    }

    /**
     * The whole settings as they are saved and sent to the form: every key, known values only.
     *
     * @param  array<string, mixed>  $settings
     * @return array{primary_color: ?string, secondary_color: ?string, text_color: string, show: array<string, bool>, photo_shape: string, name_size: string, slogan: array<string, string>, disclaimer: array<string, string>, secondary_name: bool}
     */
    public static function normalize(array $settings): array
    {
        $show = (array) ($settings['show'] ?? []);

        return [
            'primary_color' => self::color($settings['primary_color'] ?? null),
            'secondary_color' => self::color($settings['secondary_color'] ?? null),
            'text_color' => self::color($settings['text_color'] ?? null) ?? self::DEFAULT_TEXT_COLOR,
            'show' => collect(self::FIELDS)->mapWithKeys(fn (string $field) => [$field => (bool) ($show[$field] ?? true)])->all(),
            'photo_shape' => self::oneOf($settings['photo_shape'] ?? null, self::PHOTO_SHAPES, 'round'),
            'name_size' => self::oneOf($settings['name_size'] ?? null, array_keys(self::NAME_SIZES), 'normal'),
            'slogan' => self::texts($settings['slogan'] ?? null, self::MAX_SLOGAN),
            'disclaimer' => self::texts($settings['disclaimer'] ?? null, self::MAX_DISCLAIMER),
            'secondary_name' => (bool) ($settings['secondary_name'] ?? false),
        ];
    }

    public function shows(string $field): bool
    {
        return $this->show[$field];
    }

    private static function color(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^#[0-9A-Fa-f]{6}$/D', $value) ? Str::upper($value) : null;
    }

    /**
     * @param  list<string>  $allowed
     */
    private static function oneOf(mixed $value, array $allowed, string $default): string
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }

    /**
     * A text in every language, empty where there is none.
     *
     * @return array<string, string>
     */
    private static function texts(mixed $values, int $max): array
    {
        return collect(array_keys(config('app.locales')))
            ->mapWithKeys(fn (string $locale) => [$locale => is_array($values) && is_string($values[$locale] ?? null) ? mb_substr(trim($values[$locale]), 0, $max) : ''])
            ->all();
    }
}
