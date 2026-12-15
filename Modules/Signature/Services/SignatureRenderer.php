<?php

namespace Modules\Signature\Services;

use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Employee\Enums\SocialPlatform;
use Modules\Signature\Support\SignatureData;
use Modules\Signature\Support\SignatureSettings;

/**
 * Draws a signature as HTML every mail client understands: nested tables, inline styles, images
 * with fixed sizes. The layouts are our own Blade files; the settings choose among what they offer
 * and every value is escaped, so nothing an admin or an employee writes becomes markup. Only what
 * is there is handed to the layout: a missing value has no row, no separator and no cell.
 */
class SignatureRenderer
{
    public const LAYOUTS = ['photo-side', 'logo-side', 'compact'];

    public const FONT = "font-family:'IBM Plex Sans Arabic',Tahoma,Arial,sans-serif;";

    /** The size the photo is shown at; its file is twice that, for sharp screens. */
    private const PHOTO_SIZE = 88;

    /** The most room the logo takes, width × height. */
    private const LOGO_BOX = ['photo-side' => [140, 44], 'logo-side' => [120, 88]];

    /**
     * The words of the signature, in its own language whatever the admin's is.
     */
    private const LABELS = [
        'ar' => ['work_phone' => 'هاتف', 'extension' => 'تحويلة', 'mobile_phone' => 'جوال', 'whatsapp' => 'واتساب', 'email' => 'بريد', 'website' => 'موقع', 'address' => 'العنوان', 'photo' => 'صورة :name', 'logo' => 'شعار :name', 'linkedin' => 'لينكدإن', 'x' => 'إكس', 'facebook' => 'فيسبوك', 'instagram' => 'إنستغرام'],
        'en' => ['work_phone' => 'Phone', 'extension' => 'Ext.', 'mobile_phone' => 'Mobile', 'whatsapp' => 'WhatsApp', 'email' => 'Email', 'website' => 'Web', 'address' => 'Address', 'photo' => 'Photo of :name', 'logo' => ':name logo', 'linkedin' => 'LinkedIn', 'x' => 'X', 'facebook' => 'Facebook', 'instagram' => 'Instagram'],
    ];

    public function render(string $layout, SignatureSettings $settings, SignatureData $data, string $locale): string
    {
        if (! in_array($layout, self::LAYOUTS, true)) {
            throw new InvalidArgumentException("Unknown signature layout: {$layout}");
        }

        $rtl = (config("app.locales.{$locale}.dir") ?? 'ltr') === 'rtl';
        $other = collect(array_keys(config('app.locales')))->first(fn (string $code) => $code !== $locale);
        $text = fn (string $field, string $locale): ?string => $this->line($data->text($field, $locale));

        $name = $text('name', $locale);
        $secondaryName = $settings->secondaryName ? $this->line($data->name[$other] ?? null) : null;
        $company = $text('company', $locale);
        $secondaryCompany = $this->line($data->company[$other] ?? null);

        $html = view("signature::layouts.{$layout}", [
            'font' => self::FONT,
            // The marks on both sides keep two neighbours apart: without them "number | address" in an
            // Arabic line is read as one English run, and the two change places.
            'separator' => sprintf('<span style="color:#C9C4B8;">%1$s|%1$s</span>', $rtl ? '&rlm;' : '&lrm;'),
            'settings' => $settings,
            'nameSize' => SignatureSettings::NAME_SIZES[$settings->nameSize],
            'dir' => $rtl ? 'rtl' : 'ltr',
            'start' => $rtl ? 'right' : 'left',
            'end' => $rtl ? 'left' : 'right',
            'otherDir' => config("app.locales.{$other}.dir") ?? 'ltr',
            'name' => $name,
            'secondaryName' => $secondaryName !== $name ? $secondaryName : null,
            // The title and the department share a line.
            'position' => array_values(array_filter([
                $settings->shows('job_title') ? $text('jobTitle', $locale) : null,
                $settings->shows('department') ? $text('department', $locale) : null,
            ])),
            'company' => $company,
            'secondaryCompany' => $secondaryCompany !== $company ? $secondaryCompany : null,
            'photo' => $this->photo($settings, $data, $this->label('photo', $locale, ['name' => (string) $name])),
            'logo' => $this->logo($layout, $settings, $data, $this->label('logo', $locale, ['name' => (string) ($company ?? $name)])),
            'rows' => $this->rows($settings, $data, $locale, short: $layout === 'compact'),
            'slogan' => $this->line($settings->slogan[$locale] ?? null),
            'disclaimer' => array_values(array_filter(array_map($this->line(...), preg_split('/\R/u', $settings->disclaimer[$locale] ?? '') ?: []))),
        ])->render();

        // الأسطر والمسافات في ملف القالب ليست من التوقيع
        return trim(preg_replace('/\s*\n\s*/', '', $html));
    }

    /**
     * The contact lines, each a list of what stands in it. $short leaves out the words an address
     * does not need.
     *
     * @return list<list<array{label: ?string, text: string, href: ?string, ltr: bool}>>
     */
    private function rows(SignatureSettings $settings, SignatureData $data, string $locale, bool $short): array
    {
        $item = fn (string $field, ?string $text, ?string $href = null, bool $ltr = true, bool $label = true): ?array => ! $settings->shows($field) || ($text = $this->line($text)) === null
            ? null
            : ['label' => $label ? $this->label($field, $locale) : null, 'text' => $text, 'href' => $href, 'ltr' => $ltr];

        $whatsapp = $this->safeUrl($data->whatsappUrl);

        $rows = [
            [
                $item('work_phone', $data->workPhone, $this->telephone($data->workPhone)),
                $item('extension', $data->extension),
            ],
            [
                $item('mobile_phone', $data->mobilePhone, $this->telephone($data->mobilePhone)),
                $whatsapp === null ? null : $item('whatsapp', $this->label('whatsapp', $locale), $whatsapp, ltr: false, label: false),
            ],
            [$item('email', $data->email, filter_var($data->email, FILTER_VALIDATE_EMAIL) ? 'mailto:'.$data->email : null, label: ! $short)],
            [$item('website', $this->websiteText($data->website), $this->safeUrl($data->website), label: ! $short)],
            [$item('address', $data->text('address', $locale), ltr: false, label: ! $short)],
            $settings->shows('social') ? $this->socialLinks($data, $locale) : [],
        ];

        return array_values(array_filter(array_map(fn (array $row) => array_values(array_filter($row)), $rows)));
    }

    /**
     * @return list<array{label: null, text: string, href: string, ltr: bool}>
     */
    private function socialLinks(SignatureData $data, string $locale): array
    {
        return collect($data->socialLinks)
            ->filter(fn (array $link) => $this->safeUrl($link['url']) !== null)
            ->map(fn (array $link) => [
                'label' => null,
                'text' => $link['platform'] === SocialPlatform::OTHER
                    ? (string) preg_replace('/^www\./i', '', (string) parse_url($link['url'], PHP_URL_HOST))
                    : $this->label(Str::lower($link['platform']->name), $locale),
                'href' => $link['url'],
                'ltr' => $link['platform'] === SocialPlatform::OTHER,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{url: string, size: int, alt: string}|null
     */
    private function photo(SignatureSettings $settings, SignatureData $data, string $alt): ?array
    {
        $url = $data->photoUrls[$settings->photoShape] ?? null;

        return $settings->shows('photo') && $url !== null ? ['url' => $url, 'size' => self::PHOTO_SIZE, 'alt' => $alt] : null;
    }

    /**
     * The logo as large as its box allows, never larger than its file.
     *
     * @return array{url: string, width: int, height: int, alt: string}|null
     */
    private function logo(string $layout, SignatureSettings $settings, SignatureData $data, string $alt): ?array
    {
        if (! $settings->shows('logo') || $data->logo === null || ! isset(self::LOGO_BOX[$layout])) {
            return null;
        }

        [$width, $height] = self::LOGO_BOX[$layout];
        $scale = min($width / $data->logo['width'], $height / $data->logo['height'], 1);

        return [
            'url' => $data->logo['url'],
            'width' => max(1, (int) round($data->logo['width'] * $scale)),
            'height' => max(1, (int) round($data->logo['height'] * $scale)),
            'alt' => $alt,
        ];
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function label(string $key, string $locale, array $replace = []): string
    {
        return __((self::LABELS[$locale] ?? self::LABELS['en'])[$key], $replace, $locale);
    }

    /**
     * A value as one line of text, or null when there is nothing to show.
     */
    private function line(?string $text): ?string
    {
        $text = Str::squish((string) $text);

        return $text === '' ? null : $text;
    }

    /**
     * An https address, or null: nothing else is linked.
     */
    private function safeUrl(?string $url): ?string
    {
        return preg_match('~^https://[^\s/?#"\'<>\\\\]+([/?#][^\s"\'<>\\\\]*)?$~iu', (string) $url) === 1 ? $url : null;
    }

    private function telephone(?string $phone): ?string
    {
        $digits = preg_replace('/[^0-9+]/', '', (string) $phone);

        return preg_match('/^\+?[0-9]{3,20}$/', $digits) === 1 ? 'tel:'.$digits : null;
    }

    /**
     * The website as people write it. A plain http one is shown without a link.
     */
    private function websiteText(?string $url): ?string
    {
        $secure = $this->safeUrl($url) ?? $this->safeUrl(preg_replace('~^http://~i', 'https://', (string) $url));

        return $secure === null ? null : rtrim(preg_replace('~^https://(www\.)?~i', '', $secure), '/');
    }
}
