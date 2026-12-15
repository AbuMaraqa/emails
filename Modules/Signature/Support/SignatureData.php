<?php

namespace Modules\Signature\Support;

use Illuminate\Support\Str;
use Modules\Company\Entities\Company;
use Modules\Employee\Entities\Department;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Entities\SocialLink;
use Modules\Employee\Enums\SocialPlatform;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\Domain;
use Modules\Signature\Http\Controllers\SignatureImageController;

/**
 * What a signature says: plain values, not escaped (the renderer does that). A translated field
 * holds its text by language; anything unknown is null or empty and leaves no trace.
 */
final readonly class SignatureData
{
    /**
     * @param  array<string, ?string>  $name  locale => text, like the other translated fields
     * @param  array<string, ?string>  $jobTitle
     * @param  array<string, ?string>  $department
     * @param  array<string, ?string>  $company
     * @param  array<string, ?string>  $address
     * @param  list<array{platform: SocialPlatform, url: string}>  $socialLinks  without WhatsApp
     * @param  array<string, string>  $photoUrls  shape => address, empty without a photo
     * @param  array{url: string, width: int, height: int}|null  $logo
     */
    public function __construct(
        public array $name,
        public array $jobTitle = [],
        public array $department = [],
        public array $company = [],
        public array $address = [],
        public ?string $workPhone = null,
        public ?string $extension = null,
        public ?string $mobilePhone = null,
        public ?string $whatsappUrl = null,
        public ?string $email = null,
        public ?string $website = null,
        public array $socialLinks = [],
        public array $photoUrls = [],
        public ?array $logo = null,
    ) {}

    /**
     * The account's employee and company. A shared account (info@), or one without an employee,
     * speaks for the company; the company's phone and website stand in for the ones an employee
     * does not have.
     */
    public static function fromAccount(Account $account, ?SignatureSource $source = null): self
    {
        $source ??= SignatureSource::of($account);

        return self::make($source->company ?? new Company, $source->employee, $account->email);
    }

    /**
     * The same, for an employee who may have no account yet (the preview).
     */
    public static function fromEmployee(Employee $employee, Company $company, ?string $email): self
    {
        return self::make($company, $employee, $email);
    }

    /**
     * An example person in the real company: its name, logo, phone and website. For a company
     * without employees; whoever shows it says it is an example.
     */
    public static function sample(Company $company): self
    {
        $domain = $company->exists ? Domain::forCompany($company->id)->orderBy('id')->value('name') : null;
        $name = self::translations($company, 'name');

        return new self(
            name: ['ar' => 'اسم الموظف', 'en' => 'Employee Name'],
            jobTitle: ['ar' => 'المسمى الوظيفي', 'en' => 'Job Title'],
            department: ['ar' => 'القسم', 'en' => 'Department'],
            company: array_filter($name) === [] ? ['ar' => 'اسم الشركة', 'en' => 'Company Name'] : $name,
            address: self::translations($company, 'address'),
            workPhone: $company->phone ?: '+970 2 000 0000',
            extension: '100',
            mobilePhone: '+970 590 000 000',
            whatsappUrl: 'https://wa.me/970590000000',
            email: 'name@'.($domain ?? 'example.com'),
            website: $company->website ?: 'https://'.($domain ?? 'example.com'),
            socialLinks: [['platform' => SocialPlatform::LINKEDIN, 'url' => 'https://www.linkedin.com']],
            photoUrls: collect(SignatureImageController::SHAPES)
                ->mapWithKeys(fn (string $shape) => [$shape => PublicAddress::of("images/signature/example-{$shape}.png")])
                ->all(),
            logo: self::logo($company),
        );
    }

    /**
     * A translated field in this language, or in another one when it is missing.
     */
    public function text(string $field, string $locale): ?string
    {
        return collect([$this->{$field}[$locale] ?? null, ...array_values($this->{$field})])->first(fn (?string $text) => filled($text));
    }

    private static function make(Company $company, ?Employee $employee, ?string $email): self
    {
        $links = $employee?->socialLinks ?? collect();
        $mobile = $employee?->mobile_phone;

        return new self(
            name: $employee === null ? self::translations($company, 'name') : self::names($employee),
            jobTitle: $employee === null ? [] : self::translations($employee, 'job_title'),
            department: $employee?->department === null ? [] : self::translations($employee->department, 'name'),
            // Without an employee the company is the name already.
            company: $employee === null ? [] : self::translations($company, 'name'),
            address: self::translations($company, 'address'),
            workPhone: $employee?->work_phone ?: $company->phone,
            extension: $employee?->extension,
            mobilePhone: $mobile,
            whatsappUrl: $links->first(fn (SocialLink $link) => $link->platform === SocialPlatform::WHATSAPP)?->url ?? self::whatsapp($mobile),
            email: $email,
            website: $employee?->website ?: $company->website,
            socialLinks: $links->reject(fn (SocialLink $link) => $link->platform === SocialPlatform::WHATSAPP)
                ->map(fn (SocialLink $link) => ['platform' => $link->platform, 'url' => $link->url])
                ->values()
                ->all(),
            photoUrls: $employee === null ? [] : array_filter(collect(SignatureImageController::SHAPES)
                ->mapWithKeys(fn (string $shape) => [$shape => $employee->signaturePhotoUrl($shape)])
                ->all()),
            logo: self::logo($company),
        );
    }

    /**
     * @return array<string, ?string>
     */
    private static function names(Employee $employee): array
    {
        return collect(array_keys(config('app.locales')))
            ->mapWithKeys(function (string $locale) use ($employee): array {
                $translation = $employee->translate($locale, false);

                return [$locale => trim($translation?->first_name.' '.$translation?->last_name) ?: null];
            })
            ->all();
    }

    /**
     * @return array<string, ?string>
     */
    private static function translations(Company|Employee|Department $model, string $attribute): array
    {
        return collect(array_keys(config('app.locales')))
            ->mapWithKeys(fn (string $locale) => [$locale => $model->translate($locale, false)?->{$attribute}])
            ->all();
    }

    /**
     * WhatsApp opens on an international number only: a local one does not say its country.
     */
    private static function whatsapp(?string $phone): ?string
    {
        $digits = preg_replace('/[^0-9+]/', '', (string) $phone);

        return preg_match('/^(?:\+|00)([1-9][0-9]{7,14})$/', $digits, $match) ? 'https://wa.me/'.$match[1] : null;
    }

    /**
     * @return array{url: string, width: int, height: int}|null
     */
    private static function logo(Company $company): ?array
    {
        $path = $company->signatureLogoPath();
        $size = $path === null ? false : @getimagesize($path);

        return $size === false ? null : ['url' => (string) $company->signatureLogoUrl(), 'width' => $size[0], 'height' => $size[1]];
    }
}
