<?php

namespace Tests\Feature\Signature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Company\Entities\Company;
use Modules\Employee\Entities\Employee;
use Tests\Concerns\MakesSignatures;
use Tests\DatabaseTestCase;

/**
 * The images inside a signature: recipients load them, so their addresses are public, never change
 * and say nothing. A sent mail keeps the address it was sent with.
 */
class SignatureImageTest extends DatabaseTestCase
{
    use MakesSignatures;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        Storage::fake('media-private');
    }

    public function test_photo_address_survives_a_new_photo(): void
    {
        $employee = $this->employeeWithPhoto([200, 30, 30]);
        $url = $employee->signaturePhotoUrl('round');

        $this->assertMatchesRegularExpression('~^'.preg_quote(rtrim(config('app.url'), '/'), '~').'/media/signature/photo/[A-Za-z0-9]{40}\.png\?shape=round$~', $url);

        $red = $this->image($this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png'));
        $this->assertSame([176, 176], [imagesx($red), imagesy($red)]);
        $this->assertGreaterThan(150, $this->pixel($red, 88, 88)['red']);

        $employee->addPhoto($this->photo([30, 30, 200]));

        $this->assertSame($url, $employee->fresh()->signaturePhotoUrl('round'));
        $this->assertGreaterThan(150, $this->pixel($this->image($this->get($url)->assertOk()), 88, 88)['blue']);

        // The logo works the same way.
        $company = $employee->company()->withoutGlobalScopes()->first();
        $this->assertNull($company->signatureLogoUrl());
        $company->addLogo(UploadedFile::fake()->image('logo.png', 300, 100));
        $logo = $company->fresh()->signatureLogoUrl();
        $this->assertSame(300, imagesx($this->image($this->get($logo)->assertOk())));
        $company->fresh()->addLogo(UploadedFile::fake()->image('logo.png', 200, 100));
        $this->assertSame($logo, $company->fresh()->signatureLogoUrl());
        $this->assertSame(200, imagesx($this->image($this->get($logo)->assertOk())));
    }

    /**
     * Outlook ignores border-radius: the circle is drawn into the image, with a soft edge.
     */
    public function test_round_photo_has_transparent_corners_and_a_smooth_edge(): void
    {
        $employee = $this->employeeWithPhoto([200, 30, 30]);

        $round = $this->image($this->get($employee->signaturePhotoUrl('round')));
        $this->assertSame(127, $this->pixel($round, 0, 0)['alpha']);
        $this->assertSame(0, $this->pixel($round, 88, 88)['alpha']);
        $edge = collect(range(0, 40))->map(fn (int $x) => $this->pixel($round, $x, 40)['alpha']);
        $this->assertTrue($edge->contains(fn (int $alpha) => $alpha > 0 && $alpha < 127), 'The edge must not be jagged.');

        $square = $this->image($this->get($employee->signaturePhotoUrl('square')));
        $this->assertSame(0, $this->pixel($square, 0, 0)['alpha']);

        // Round unless asked otherwise; anything else is not a shape.
        $this->assertSame(127, $this->pixel($this->image($this->get(Str::before($employee->signaturePhotoUrl('round'), '?'))), 0, 0)['alpha']);
        $this->get(Str::before($employee->signaturePhotoUrl('round'), '?').'?shape=star')->assertNotFound();
    }

    public function test_no_session_cookie_is_sent(): void
    {
        $employee = $this->employeeWithPhoto([200, 30, 30]);
        $url = $employee->signaturePhotoUrl('round');

        $response = $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame([], $response->headers->getCookies());
        $this->assertTrue($response->headers->hasCacheControlDirective('public'));
        $this->assertSame('3600', $response->headers->getCacheControlDirective('max-age'));

        $missing = $this->get($this->address('photo', Str::random(40)))->assertNotFound();
        $this->assertSame([], $missing->headers->getCookies());

        $middleware = app('router')->gatherRouteMiddleware(Route::getRoutes()->getByName('signature-images.show'));
        $this->assertSame([], array_values(array_filter($middleware, fn ($name) => is_string($name) && Str::contains($name, ['Session', 'Cookie']))));
    }

    public function test_unknown_token_is_404(): void
    {
        $employee = $this->employeeWithPhoto([200, 30, 30]);
        $token = Str::between($employee->signaturePhotoUrl('round'), '/photo/', '.png');

        $answers = collect([
            $this->address('photo', Str::random(40)),
            $this->address('photo', 'short'),
            $this->address('photo', (string) $employee->id),
            $this->address('photo', strrev($token)),
            // An employee's token opens no logo.
            $this->address('logo', $token),
            $this->address('other', $token),
        ])->map(fn (string $url) => $this->get($url)->assertNotFound());

        // Nothing tells a wrong token from a person who does not exist, and no page is drawn for it.
        $this->assertSame([''], $answers->take(5)->map(fn (TestResponse $response) => (string) $response->getContent())->unique()->values()->all());
    }

    public function test_removed_photo_is_a_transparent_pixel(): void
    {
        $employee = $this->employeeWithPhoto([200, 30, 30]);
        $url = $employee->signaturePhotoUrl('round');
        $this->get($url)->assertOk();

        $employee->fresh()->clearMediaCollection('photo');

        $this->assertNull($employee->fresh()->signaturePhotoUrl('round'));
        $pixel = $this->image($this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png'));
        $this->assertSame([1, 1], [imagesx($pixel), imagesy($pixel)]);
        $this->assertSame(127, $this->pixel($pixel, 0, 0)['alpha']);

        // No size of the old photo stays on the disk.
        $this->assertSame([], Storage::disk('media-private')->allFiles());

        // A deleted employee's photo is no longer shown to anyone, and old mails show no broken image.
        $deleted = $this->employeeWithPhoto([200, 30, 30]);
        $url = $deleted->signaturePhotoUrl('square');
        $deleted->delete();
        $this->assertSame(1, imagesx($this->image($this->get($url)->assertOk())));
    }

    /**
     * The folder of the photo's sizes may be gone (a restored backup, a cleaned disk): it is made again.
     */
    public function test_a_missing_conversions_folder_is_made_again(): void
    {
        $employee = $this->employeeWithPhoto([200, 30, 30]);
        $this->assertTrue(File::deleteDirectory(dirname(Employee::signaturePhotoFile($employee->getFirstMedia('photo'), 'round'))));

        $this->assertSame(176, imagesx($this->image($this->get($employee->signaturePhotoUrl('round'))->assertOk())));
        $this->assertFileExists(Employee::signaturePhotoFile($employee->getFirstMedia('photo'), 'round'));
    }

    /**
     * Two requests make the token at once. Inside a transaction (the job that draws) MySQL keeps
     * showing the row as it was when the transaction began: without a token, though the other request
     * has saved one. Two real connections, and a company saved for both to see.
     */
    public function test_of_two_tokens_made_at_once_the_first_one_wins(): void
    {
        $default = DB::getDefaultConnection();
        config(['database.connections.first' => config("database.connections.{$default}"), 'database.connections.second' => config("database.connections.{$default}")]);
        $table = (new Company)->getTable();
        $id = DB::connection('first')->table($table)->insertGetId(['slug' => 'race-'.Str::lower(Str::random(8))]);

        try {
            DB::setDefaultConnection('second');
            DB::beginTransaction();
            $company = Company::withoutGlobalScopes()->findOrFail($id);
            $this->assertNull($company->signature_token);

            DB::connection('first')->table($table)->where('id', $id)->update(['signature_token' => 'saved-first']);

            $this->assertSame('saved-first', (fn () => $this->signatureToken())->call($company));
            $this->assertSame('saved-first', $company->signature_token);
        } finally {
            DB::rollBack();
            DB::setDefaultConnection($default);
            DB::connection('first')->table($table)->where('id', $id)->delete();
            DB::purge('first');
            DB::purge('second');
        }
    }

    public function test_old_signature_conversion_needs_a_signature(): void
    {
        $employee = $this->employeeWithPhoto([200, 30, 30]);
        $media = $employee->getFirstMedia('photo');

        $this->get(route('employee-photos.show', ['uuid' => $media->uuid, 'conversion' => 'signature']))->assertForbidden();
        $this->assertStringContainsString('signature=', $employee->photoUrl('signature'));
        $this->get($employee->photoUrl('signature'))->assertOk();
    }

    /**
     * Behind nginx every request comes from the same machine: the limit counts the real reader.
     */
    public function test_the_limit_counts_the_client_behind_the_proxy(): void
    {
        config(['trustedproxy.proxies' => '127.0.0.1']);
        $url = $this->employeeWithPhoto([200, 30, 30])->signaturePhotoUrl('round');
        $left = fn (string $client) => $this->withHeader('X-Forwarded-For', $client)->get($url)->assertOk()->headers->get('X-RateLimit-Remaining');

        $this->assertSame('599', $left('203.0.113.1'));
        $this->assertSame('598', $left('203.0.113.1'));
        $this->assertSame('599', $left('203.0.113.2'));
    }

    /**
     * The address comes from APP_URL whoever makes it, and is https on the live site.
     */
    public function test_addresses_are_https_in_production(): void
    {
        $employee = $this->employeeWithPhoto([200, 30, 30]);

        config(['app.url' => 'https://id.example.test']);
        $this->assertStringStartsWith('https://id.example.test/media/signature/photo/', $employee->signaturePhotoUrl('round'));

        config(['app.url' => 'http://id.example.test']);
        $this->app['env'] = 'production';
        $this->assertStringStartsWith('https://id.example.test/media/signature/photo/', $employee->signaturePhotoUrl('round'));
        $this->app['env'] = 'testing';
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $colour
     */
    private function employeeWithPhoto(array $colour): Employee
    {
        $employee = $this->makeEmployee($this->makeCompany(), 'Shadi');
        $employee->addPhoto($this->photo($colour));

        return $employee->fresh() ?? Employee::withoutCompanyScope()->findOrFail($employee->id);
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $colour
     */
    private function photo(array $colour): UploadedFile
    {
        $image = imagecreatetruecolor(500, 400);
        imagefill($image, 0, 0, imagecolorallocate($image, ...$colour));
        $path = tempnam(sys_get_temp_dir(), 'photo');
        imagepng($image, $path);

        return new UploadedFile($path, 'me.png', 'image/png', null, true);
    }

    private function address(string $kind, string $token): string
    {
        return $this->siteUrl("/media/signature/{$kind}/{$token}.png");
    }

    private function image(TestResponse $response): \GdImage
    {
        ob_start();
        $response->baseResponse->sendContent();
        $image = imagecreatefromstring((string) ob_get_clean());
        $this->assertInstanceOf(\GdImage::class, $image);

        return $image;
    }

    /**
     * @return array{red: int, green: int, blue: int, alpha: int}
     */
    private function pixel(\GdImage $image, int $x, int $y): array
    {
        return imagecolorsforindex($image, imagecolorat($image, $x, $y));
    }
}
