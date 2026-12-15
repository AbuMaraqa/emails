<?php

namespace Tests\Feature\Signature;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Company\Entities\Company;
use Modules\Employee\Enums\SocialPlatform;
use Modules\Signature\Services\SignatureRenderer;
use Modules\Signature\Support\SignatureData;
use Modules\Signature\Support\SignatureSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesSignatures;
use Tests\DatabaseTestCase;

/**
 * The HTML of a signature: what mail clients can draw, nothing a person typed runs or breaks it,
 * and what is missing leaves no trace.
 */
class SignatureRendererTest extends DatabaseTestCase
{
    use MakesSignatures;

    private const LAYOUTS = ['photo-side', 'logo-side', 'compact'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://id.example.test']);
        Storage::fake('media');
        Storage::fake('media-private');
    }

    public function test_photo_layout_shows_every_enabled_field(): void
    {
        $html = $this->render('photo-side', settings: ['slogan' => ['ar' => 'أناقة تدوم'], 'disclaimer' => ['ar' => 'هذه الرسالة سرية'], 'secondary_name' => true]);

        foreach (self::shown() as $field => $value) {
            $this->assertStringContainsString($value, $html, $field);
        }

        foreach (['أناقة تدوم', 'هذه الرسالة سرية', 'Shadi Maraqa', 'href="tel:+97022222222"', 'href="tel:0565055993"', 'href="https://wa.me/970565055993"', 'href="mailto:shadi@mazayaco.ps"', 'href="https://mazayaco.ps"'] as $value) {
            $this->assertStringContainsString($value, $html);
        }

        // Each field can be switched off for the whole template.
        foreach (self::shown() as $field => $value) {
            $this->assertStringNotContainsString($value, $this->render('photo-side', settings: ['show' => [$field => false]]), $field);
        }
    }

    /**
     * Without one value the signature is the one made with the value's own markup cut out: nothing
     * empty is left, and no separator at either end or twice in a row.
     */
    #[DataProvider('missingFields')]
    public function test_missing_fields_leave_no_empty_rows(array $missing): void
    {
        foreach (self::LAYOUTS as $layout) {
            foreach (['ar', 'en'] as $locale) {
                $html = $this->render($layout, array_fill_keys($missing, null), locale: $locale);
                $where = "{$layout} {$locale}: ".implode(', ', $missing);

                $this->assertNoLeftovers($html, $where);
                $this->assertStringContainsString($locale === 'ar' ? 'شادي مرقة' : 'Shadi Maraqa', $html);
            }
        }
    }

    /**
     * @return iterable<string, array{0: list<string>}>
     */
    public static function missingFields(): iterable
    {
        $fields = ['photoUrls', 'logo', 'jobTitle', 'department', 'company', 'address', 'workPhone', 'extension', 'mobilePhone', 'whatsappUrl', 'email', 'website', 'socialLinks'];

        yield 'nothing' => [[]];

        foreach ($fields as $field) {
            yield $field => [[$field]];
        }

        yield 'photo and logo' => [['photoUrls', 'logo']];
        yield 'title and department' => [['jobTitle', 'department']];
        yield 'both phones' => [['workPhone', 'extension', 'mobilePhone', 'whatsappUrl']];
        yield 'everything but the name' => [$fields];
    }

    public function test_values_are_escaped(): void
    {
        $evil = '<script>alert("x")</script> & \'Sons\'';
        $texts = ['ar' => $evil, 'en' => $evil];

        foreach (self::LAYOUTS as $layout) {
            $html = $this->render(
                $layout,
                ['name' => $texts, 'jobTitle' => $texts, 'department' => $texts, 'company' => $texts, 'address' => $texts, 'workPhone' => '"><img src=x onerror=alert(1)>', 'extension' => '<b>1</b>', 'email' => '"><script>@x.com'],
                ['slogan' => $texts, 'disclaimer' => $texts, 'secondary_name' => true],
            );

            $this->assertStringNotContainsString('<script', $html);
            $this->assertStringNotContainsString('<img src=x', $html);
            $this->assertStringNotContainsString('<b>', $html);
            $this->assertStringContainsString('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt; &amp; &#039;Sons&#039;', $html);
            $this->assertNoLeftovers($html, $layout);
        }

        // Settings written by hand in the database do not reach a style either.
        $html = $this->render('photo-side', settings: ['primary_color' => 'red;background:url(http://x)', 'text_color' => '#12345', 'photo_shape' => 'star', 'name_size' => '99px']);
        $this->assertStringNotContainsString('url(', $html);
        $this->assertStringContainsString('#1B2A5E', $html);
    }

    public function test_only_safe_links(): void
    {
        foreach (['javascript:alert(1)', 'http://plain.example', 'data:text/html,x', 'https:///nohost', "https://x.example/\"onclick=\"a", 'HTTPS ://x', 'ftp://x.example'] as $url) {
            foreach (self::LAYOUTS as $layout) {
                $html = $this->render($layout, [
                    'website' => $url,
                    'whatsappUrl' => $url,
                    'socialLinks' => [['platform' => SocialPlatform::LINKEDIN, 'url' => $url]],
                ]);

                foreach ($this->elements($html, 'a') as $link) {
                    $this->assertMatchesRegularExpression('~^(tel:\+?\d+|mailto:[^\s"<>]+@[^\s"<>]+)$~', $link->getAttribute('href'), "{$layout}: {$url}");
                }
            }
        }

        foreach (self::LAYOUTS as $layout) {
            foreach ($this->elements($this->render($layout), 'a') as $link) {
                $this->assertMatchesRegularExpression('~^(https://[^\s"<>]+|tel:\+?\d+|mailto:[^\s"<>]+@[^\s"<>]+)$~', $link->getAttribute('href'));
            }
        }
    }

    public function test_arabic_is_rtl_with_ltr_values(): void
    {
        foreach (self::LAYOUTS as $layout) {
            $html = $this->render($layout);
            $table = $this->elements($html, 'table')[0];
            $this->assertSame('rtl', $table->getAttribute('dir'));
            $this->assertStringContainsString('text-align:right', $table->getAttribute('style'));

            foreach (['+970 2 222 2222', '056 505 5993', 'shadi@mazayaco.ps', 'mazayaco.ps'] as $value) {
                $holder = collect($this->elements($html, '*'))->last(fn (DOMElement $element) => trim($element->textContent) === $value);
                $this->assertSame('ltr', $holder?->getAttribute('dir'), "{$layout}: {$value}");
            }

            // Two English values side by side would change places: each separator holds them apart.
            $this->assertSame(substr_count($html, '|'), substr_count($html, '&rlm;|&rlm;'), $layout);

            $english = $this->elements($this->render($layout, locale: 'en'), 'table')[0];
            $this->assertSame('ltr', $english->getAttribute('dir'));
            $this->assertStringContainsString('text-align:left', $english->getAttribute('style'));
        }

        // A value known in the other language only is better than nothing.
        $html = $this->render('photo-side', ['jobTitle' => ['ar' => 'مدير المبيعات', 'en' => null]], locale: 'en');
        $this->assertStringContainsString('مدير المبيعات', $html);
    }

    /**
     * Roundcube's editor drops `dir` from a <span>: the style says it too.
     */
    public function test_every_direction_is_in_the_style_too(): void
    {
        foreach (self::LAYOUTS as $layout) {
            foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $dir) {
                $html = $this->render($layout, settings: ['secondary_name' => true], locale: $locale);
                $directed = array_filter($this->elements($html, '*'), fn (DOMElement $element) => $element->hasAttribute('dir'));

                $this->assertSame(['ltr', 'rtl'], collect($directed)->map(fn (DOMElement $element) => $element->getAttribute('dir'))->unique()->sort()->values()->all());

                foreach ($directed as $element) {
                    $this->assertMatchesRegularExpression('/(^|;)\s*direction:'.$element->getAttribute('dir').';/', $element->getAttribute('style'), "{$layout} {$locale}: {$element->textContent}");
                }

                $this->assertSame($dir, reset($directed)->getAttribute('dir'));
            }
        }
    }

    public function test_output_uses_only_mail_safe_markup(): void
    {
        foreach (self::LAYOUTS as $layout) {
            foreach (['ar', 'en'] as $locale) {
                $html = $this->render($layout, $this->realImages(), ['slogan' => ['ar' => 'أناقة', 'en' => 'Elegance'], 'disclaimer' => ['ar' => 'سري', 'en' => 'Secret']], $locale);

                $this->assertDoesNotMatchRegularExpression('/<(style|script|link|svg|div|form|iframe)\b|\sclass=|\sid=|\son\w+=|flex|grid|position:|background-image|background:|url\(|webp|data:/i', $html);

                foreach ($this->elements($html, 'table') as $table) {
                    $this->assertSame('presentation', $table->getAttribute('role'));
                }

                foreach ($this->elements($html, 'img') as $image) {
                    $this->assertMatchesRegularExpression('~^https://id\.example\.test/media/signature/(photo|logo)/[A-Za-z0-9]{40}\.png(\?shape=round)?$~', $image->getAttribute('src'));
                    $this->assertGreaterThan(0, (int) $image->getAttribute('width'));
                    $this->assertLessThanOrEqual(600, (int) $image->getAttribute('width'));
                    $this->assertGreaterThan(0, (int) $image->getAttribute('height'));
                    $this->assertNotSame('', $image->getAttribute('alt'));
                }

                $this->assertCount(['photo-side' => 2, 'logo-side' => 1, 'compact' => 0][$layout], $this->elements($html, 'img'));
            }
        }
    }

    /**
     * Gmail clips long mails: every field on, the texts as long as they may be.
     */
    public function test_output_stays_under_10_kb(): void
    {
        $long = fn (int $length) => ['ar' => str_repeat('نص طويل ', intdiv($length, 8)), 'en' => str_repeat('long one ', intdiv($length, 9))];

        foreach (self::LAYOUTS as $layout) {
            foreach (['ar', 'en'] as $locale) {
                $html = $this->render(
                    $layout,
                    ['name' => $long(100), 'jobTitle' => $long(120), 'department' => $long(120), 'company' => $long(150), 'address' => $long(255), 'socialLinks' => array_fill(0, 6, ['platform' => SocialPlatform::LINKEDIN, 'url' => 'https://www.linkedin.com/in/'.str_repeat('a', 60)])],
                    ['slogan' => $long(200), 'disclaimer' => $long(600), 'secondary_name' => true],
                    $locale,
                );

                $this->assertLessThan(10 * 1024, strlen($html), "{$layout} {$locale}");
            }
        }
    }

    /**
     * What the signature of a real account holds, read with nobody signed in as in a job.
     */
    public function test_the_data_comes_from_the_account_and_its_own_company(): void
    {
        $company = $this->makeCompany('Mazaya');
        $company->update(['website' => 'http://mazayaco.ps', 'phone' => '+970 2 222 2222']);
        $department = $this->makeDepartment($company, 'Sales');
        $employee = $this->makeEmployee($company, 'Shadi', 'Maraqa', ['department_id' => $department->id, 'mobile_phone' => '+970 565 055 993', 'extension' => '12']);
        $account = $this->makeAccount($this->makeDomain($company, 'mazayaco.ps'), 'shadi', ['employee_id' => $employee->id]);

        $data = SignatureData::fromAccount($account->fresh() ?? $account);

        $this->assertSame('Shadi Maraqa', $data->text('name', 'ar'));
        $this->assertSame('Sales', $data->text('department', 'en'));
        $this->assertSame('Mazaya', $data->text('company', 'en'));
        $this->assertSame('shadi@mazayaco.ps', $data->email);
        // The company's phone stands in for a missing work phone, and an international mobile opens WhatsApp.
        $this->assertSame('+970 2 222 2222', $data->workPhone);
        $this->assertSame('https://wa.me/970565055993', $data->whatsappUrl);
        $this->assertSame([], $data->photoUrls);
        $this->assertNull($data->logo);

        // The employee's own link wins; a local number alone does not say which country it is in.
        $employee->update(['mobile_phone' => '056 505 5993']);
        $this->assertNull(SignatureData::fromAccount($account)->whatsappUrl);
        $employee->replaceSocialLinks([['platform' => SocialPlatform::WHATSAPP->value, 'url' => 'https://wa.me/970565055993'], ['platform' => SocialPlatform::X->value, 'url' => 'https://x.com/shadi']]);
        $data = SignatureData::fromAccount($account);
        $this->assertSame('https://wa.me/970565055993', $data->whatsappUrl);
        $this->assertSame(['https://x.com/shadi'], array_column($data->socialLinks, 'url'));

        // A shared mailbox with no employee speaks for the company.
        $shared = $this->makeAccount($account->domain()->withoutGlobalScopes()->first(), 'info');
        $this->assertSame('Mazaya', SignatureData::fromAccount($shared)->text('name', 'en'));

        // The example for a company without employees is drawn whole in every layout.
        foreach (self::LAYOUTS as $layout) {
            $html = app(SignatureRenderer::class)->render($layout, SignatureSettings::fromArray([], $company), SignatureData::sample($company), 'ar');
            $this->assertNoLeftovers($html, $layout);
            $this->assertStringContainsString('اسم الموظف', $html);
        }

        // A template for every company may be looked at before there is any company.
        $this->assertNotSame('', app(SignatureRenderer::class)->render('photo-side', SignatureSettings::fromArray([], new Company), SignatureData::sample(new Company), 'en'));
    }

    /**
     * A field and the text it shows in the Arabic signature.
     *
     * @return array<string, string>
     */
    private static function shown(): array
    {
        return [
            'photo' => 'photo.png',
            'logo' => 'logo.png',
            'job_title' => 'مدير المبيعات',
            'department' => 'قسم البيع',
            'work_phone' => '+970 2 222 2222',
            'extension' => '>120<',
            'mobile_phone' => '056 505 5993',
            'whatsapp' => 'wa.me',
            'email' => 'shadi@mazayaco.ps',
            'website' => '>mazayaco.ps<',
            'address' => 'الخليل، فلسطين',
            'social' => 'linkedin.com',
        ];
    }

    /**
     * @param  array<string, mixed>  $values  in place of the complete example's
     * @param  array<string, mixed>  $settings
     */
    private function render(string $layout, array $values = [], array $settings = [], string $locale = 'ar'): string
    {
        $lists = ['photoUrls', 'jobTitle', 'department', 'company', 'address', 'socialLinks'];

        foreach ($values as $field => $value) {
            $values[$field] = $value ?? (in_array($field, $lists, true) ? [] : null);
        }

        $data = new SignatureData(...[
            'name' => ['ar' => 'شادي مرقة', 'en' => 'Shadi Maraqa'],
            'jobTitle' => ['ar' => 'مدير المبيعات', 'en' => 'Sales Manager'],
            'department' => ['ar' => 'قسم البيع', 'en' => 'Sales Department'],
            'company' => ['ar' => 'شركة مزايا للأدوات الصحية', 'en' => 'Mazaya Sanitary Ware Co.'],
            'address' => ['ar' => 'الخليل، فلسطين', 'en' => 'Hebron, Palestine'],
            'workPhone' => '+970 2 222 2222',
            'extension' => '120',
            'mobilePhone' => '056 505 5993',
            'whatsappUrl' => 'https://wa.me/970565055993',
            'email' => 'shadi@mazayaco.ps',
            'website' => 'https://mazayaco.ps',
            'socialLinks' => [
                ['platform' => SocialPlatform::LINKEDIN, 'url' => 'https://linkedin.com/in/shadi'],
                ['platform' => SocialPlatform::OTHER, 'url' => 'https://www.behance.net/shadi'],
            ],
            'photoUrls' => ['round' => 'https://id.example.test/round-photo.png', 'square' => 'https://id.example.test/square-photo.png'],
            'logo' => ['url' => 'https://id.example.test/logo.png', 'width' => 600, 'height' => 200],
            ...$values,
        ]);

        return app(SignatureRenderer::class)->render($layout, SignatureSettings::fromArray($settings, new Company), $data, $locale);
    }

    /**
     * The photo and logo of a saved employee and company, at their real addresses.
     *
     * @return array<string, mixed>
     */
    private function realImages(): array
    {
        $company = $this->makeCompany('Mazaya');
        $company->addLogo(UploadedFile::fake()->image('logo.png', 300, 100));
        $employee = $this->makeEmployee($company, 'Shadi');
        $employee->addPhoto(UploadedFile::fake()->image('me.png', 400, 400));
        $account = $this->makeAccount($this->makeDomain($company, uniqid().'.test'), 'shadi', ['employee_id' => $employee->id]);
        $data = SignatureData::fromAccount($account);

        $this->assertSame([300, 100], [$data->logo['width'], $data->logo['height']]);

        return ['photoUrls' => $data->photoUrls, 'logo' => $data->logo];
    }

    private function assertNoLeftovers(string $html, string $where): void
    {
        foreach ($this->elements($html, '*') as $element) {
            if (in_array($element->tagName, ['td', 'tr', 'table', 'span', 'a'], true) && $element->getElementsByTagName('img')->length === 0) {
                $text = trim(str_replace(["\u{00A0}", "\u{200E}", "\u{200F}"], [' ', '', ''], $element->textContent));
                $this->assertNotSame('', $text, "{$where}: an empty <{$element->tagName}> is left.");

                if ($element->tagName === 'td' && $element->getElementsByTagName('table')->length === 0) {
                    $this->assertDoesNotMatchRegularExpression('/^\||\|$|\|\s*\||^◆?$|^·|·$/u', $text, "{$where}: a stray separator is left in \"{$text}\".");
                }
            }
        }

        // The coloured rule is the edge of the cell after the image: without the image there is none.
        foreach ($this->elements($html, 'td') as $cell) {
            if (preg_match('/border-(left|right):2px/', $cell->getAttribute('style'))) {
                $this->assertSame(1, $cell->previousElementSibling?->getElementsByTagName('img')->length, "{$where}: the rule has nothing before it.");
            }
        }

        foreach ($this->elements($html, 'tr') as $row) {
            $this->assertGreaterThan(0, $row->childElementCount, "{$where}: an empty row is left.");
        }
    }

    /**
     * @return list<DOMElement>
     */
    private function elements(string $html, string $tag): array
    {
        $document = new DOMDocument;
        $this->assertTrue(@$document->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>'));

        return iterator_to_array((new DOMXPath($document))->query('//body//'.$tag), false);
    }
}
