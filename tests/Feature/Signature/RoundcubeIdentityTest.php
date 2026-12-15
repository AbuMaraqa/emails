<?php

namespace Tests\Feature\Signature;

use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Company\Entities\Company;
use Modules\Company\Enums\CompanyStatus;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Enums\EmployeeStatus;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\SyncLog;
use Modules\Mail\Enums\AccountStatus;
use Modules\Mail\Enums\AccountType;
use Modules\Mail\Enums\SyncDirection;
use Modules\Mail\Enums\SyncStatus;
use Modules\Signature\Entities\Signature;
use Modules\Signature\Services\RoundcubeIdentityService;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\MakesSignatures;
use Tests\DatabaseTestCase;

/**
 * What the Roundcube plugin asks for: one mailbox's names and signatures, for a request signed with
 * the shared secret from an allowed address, and nothing to anyone else. The contract the plugin
 * relies on is docs/roundcube-api.md.
 */
class RoundcubeIdentityTest extends DatabaseTestCase
{
    use MakesSignatures;

    private const PATH = '/api/v1/roundcube/identity';

    private const SECRET = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    /** Every 401 says the same: what was wrong is in the platform's activity log only. */
    private const REFUSED = ['message' => 'Unauthorized'];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        Storage::fake('media-private');
        config(['services.roundcube' => ['secret' => self::SECRET, 'allowed_ips' => '127.0.0.1, 198.51.100.7']]);
    }

    public function test_a_signed_request_gets_the_identity_of_its_mailbox_only(): void
    {
        [$company, $account] = $this->signedCompany('Mazaya', 'mazayaco.ps', 'Shadi');
        $colleague = $this->makeEmployee($company, 'Colleague');
        $this->makeAccount($account->domain()->withoutGlobalScopes()->first(), 'colleague', ['employee_id' => $colleague->id]);
        $this->signedCompany('Other', 'other.ps', 'Stranger');
        $signature = $account->signatures()->firstOrFail();

        $response = $this->pull('shadi@mazayaco.ps')->assertOk()->assertExactJson([
            'managed' => true,
            'identities' => [[
                'locale' => 'ar',
                'name' => 'شادي مرقة',
                'email' => 'shadi@mazayaco.ps',
                'organization' => 'Mazaya',
                'html' => $signature->html,
                'hash' => hash('sha256', $signature->html),
                'is_default' => true,
            ]],
            'locked' => false,
        ]);

        // No session, nothing kept by a cache on the way.
        $this->assertSame([], $response->headers->getCookies());
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertGuest();
    }

    /**
     * Roundcube keeps the mailbox as the person typed it.
     */
    public function test_case_and_spaces_in_the_mailbox_do_not_matter(): void
    {
        $this->signedCompany('Mazaya', 'mazayaco.ps', 'Shadi');

        $this->pull('  Shadi@MazayaCo.PS ')->assertOk()->assertJsonPath('managed', true)->assertJsonPath('identities.0.email', 'shadi@mazayaco.ps');
        // The database compares without accents; a mailbox with one is another mailbox.
        $this->pull('shádi@mazayaco.ps')->assertOk()->assertExactJson(['managed' => false]);
    }

    public function test_both_languages_are_two_identities_the_default_first(): void
    {
        [, $account] = $this->signedCompany('Mazaya', 'mazayaco.ps', 'Shadi');
        $account->update(['signature_locales' => ['ar', 'en'], 'default_signature_locale' => 'en']);

        $identities = $this->pull('shadi@mazayaco.ps')->assertOk()->json('identities');

        $this->assertSame(['en', 'ar'], array_column($identities, 'locale'));
        $this->assertSame(['Shadi Maraqa', 'شادي مرقة'], array_column($identities, 'name'));
        $this->assertSame([true, false], array_column($identities, 'is_default'));
        $this->assertNotSame($identities[0]['hash'], $identities[1]['hash']);

        // A default that is not among the chosen languages: one of them is still the default.
        DB::table($account->getTable())->where('id', $account->id)->update(['signature_locales' => '["ar"]']);
        $identities = $this->pull('shadi@mazayaco.ps')->assertOk()->json('identities');
        $this->assertSame([['ar', true]], array_map(fn (array $identity) => [$identity['locale'], $identity['is_default']], $identities));
    }

    public function test_a_shared_mailbox_speaks_for_the_company(): void
    {
        [, $account, $employee] = $this->signedCompany('Mazaya', 'mazayaco.ps', 'Shadi');
        $this->makeAccount($account->domain()->withoutGlobalScopes()->first(), 'info', ['employee_id' => $employee->id, 'type' => AccountType::SHARED]);

        $this->pull('info@mazayaco.ps')->assertOk()
            ->assertJsonPath('identities.0.name', 'Mazaya')
            ->assertJsonPath('identities.0.organization', 'Mazaya')
            ->assertDontSee('Shadi');
    }

    public function test_a_locked_template_says_so(): void
    {
        $this->signedCompany('Mazaya', 'mazayaco.ps', 'Shadi', ['is_locked' => true]);

        $this->pull('shadi@mazayaco.ps')->assertOk()->assertJsonPath('locked', true);
    }

    /**
     * Whoever asks learns nothing about why: the bytes are the same.
     */
    public function test_unknown_suspended_and_unsigned_mailboxes_get_the_same_answer(): void
    {
        [, $suspended] = $this->signedCompany('Suspended', 'suspended.ps', 'Shadi');
        $suspended->update(['status' => AccountStatus::SUSPENDED]);
        [, $deleted] = $this->signedCompany('Deleted', 'deleted.ps', 'Shadi');
        $deleted->delete();
        [, , $left] = $this->signedCompany('Left', 'left.ps', 'Shadi');
        $left->update(['status' => EmployeeStatus::LEFT]);
        $unsigned = $this->makeCompany('Unsigned');
        $this->makeAccount($this->makeDomain($unsigned, 'unsigned.ps'), 'shadi', ['employee_id' => $this->makeEmployee($unsigned, 'Shadi')->id]);

        // A signature left behind, by a drawing that failed, is not given out either.
        [$closed, $stale] = $this->signedCompany('Closed', 'closed.ps', 'Shadi');
        DB::table($closed->getTable())->where('id', $closed->id)->update(['status' => CompanyStatus::INACTIVE->value]);
        $this->assertTrue($stale->signatures()->exists());

        $expected = $this->pull('nobody@nowhere.ps')->assertOk()->assertExactJson(['managed' => false]);

        foreach (['shadi@suspended.ps', 'shadi@deleted.ps', 'shadi@left.ps', 'shadi@unsigned.ps', 'shadi@closed.ps', 'not-an-address'] as $mailbox) {
            $this->assertSame($expected->getContent(), $this->pull($mailbox)->assertOk()->getContent(), $mailbox);
        }

        $this->assertSame(0, SyncLog::query()->count());
    }

    /**
     * The usual reasons cost about the same: none of them reads the employee, company or template.
     */
    public function test_an_unsigned_mailbox_is_not_slower_than_an_unknown_one(): void
    {
        $company = $this->makeCompany('Unsigned');
        $this->makeAccount($this->makeDomain($company, 'unsigned.ps'), 'shadi');

        $count = function (string $mailbox): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->pull($mailbox)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->assertLessThanOrEqual(1, $count('shadi@unsigned.ps') - $count('nobody@nowhere.ps'));
    }

    public function test_the_clock_may_be_a_minute_off_and_no_more(): void
    {
        $this->freezeSecond();

        foreach ([-60, 60] as $offset) {
            $this->pull('nobody@nowhere.ps', ['timestamp' => now()->timestamp + $offset])->assertOk();
        }

        foreach ([-61, 61] as $offset) {
            $this->pull('nobody@nowhere.ps', ['timestamp' => now()->timestamp + $offset])->assertUnauthorized()->assertExactJson(self::REFUSED);
        }
    }

    public function test_a_request_works_once(): void
    {
        $nonce = bin2hex(random_bytes(16));

        $this->pull('nobody@nowhere.ps', ['nonce' => $nonce])->assertOk();
        $this->pull('nobody@nowhere.ps', ['nonce' => $nonce])->assertUnauthorized()->assertExactJson(self::REFUSED);

        // Past the minute either way that a timestamp is good for.
        $this->travel(4)->minutes();
        $this->pull('nobody@nowhere.ps', ['nonce' => $nonce])->assertUnauthorized();
    }

    /**
     * The database store never removes what nobody asks for again, and a nonce is never asked for again.
     */
    public function test_expired_nonces_are_removed_every_day(): void
    {
        config(['cache.default' => 'database']);
        $count = fn (): int => DB::table('cache')->where('key', 'like', '%roundcube-nonce:%')->count();

        $this->pull('nobody@nowhere.ps')->assertOk();
        Cache::put('something-else', 1, 60);
        $this->artisan('roundcube:forget-nonces')->assertSuccessful();
        $this->assertSame(1, $count(), 'A nonce that still counts was removed.');

        $this->travel(6)->minutes();
        $this->artisan('roundcube:forget-nonces')->assertSuccessful();
        $this->assertSame(0, $count());
        $this->assertSame(1, DB::table('cache')->where('key', 'like', '%something-else')->count());

        // Nothing to do, and nothing wrong, with a store that forgets by itself.
        config(['cache.default' => 'array']);
        $this->artisan('roundcube:forget-nonces')->assertSuccessful();

        $event = collect(app(Schedule::class)->events())->first(fn (ScheduledEvent $event) => str_contains((string) $event->command, 'roundcube:forget-nonces'));
        $this->assertSame('30 3 * * *', $event?->expression);
    }

    /**
     * Someone without the secret cannot use up the nonce of a real request.
     */
    public function test_an_unsigned_request_does_not_burn_the_nonce(): void
    {
        $nonce = bin2hex(random_bytes(16));

        $this->pull('nobody@nowhere.ps', ['nonce' => $nonce, 'secret' => 'guess'])->assertUnauthorized();
        $this->pull('nobody@nowhere.ps', ['nonce' => $nonce])->assertOk();
    }

    public function test_a_changed_request_is_refused(): void
    {
        $this->signedCompany('Mazaya', 'mazayaco.ps', 'Shadi');

        $changed = [
            'body' => ['sent_body' => '{"mailbox":"shadi@mazayaco.ps"}'],
            'path' => ['path' => '/api/v1/roundcube/other'],
            'host in the path' => ['path' => $this->siteUrl(self::PATH)],
            'method' => ['method' => 'GET'],
            'secret' => ['secret' => str_repeat('f', 64)],
            'empty secret' => ['secret' => ''],
            'signature' => ['headers' => ['X-Maraqa-Signature' => str_repeat('0', 64)]],
            'timestamp' => ['headers' => ['X-Maraqa-Timestamp' => (string) (now()->timestamp + 5)]],
            'nonce' => ['headers' => ['X-Maraqa-Nonce' => str_repeat('a', 32)]],
        ];

        foreach ($changed as $what => $override) {
            $response = $this->pull('nobody@nowhere.ps', $override);

            $this->assertSame([401, self::REFUSED], [$response->status(), $response->json()], $what);
        }
    }

    public function test_a_missing_or_malformed_header_is_refused(): void
    {
        foreach (['X-Maraqa-Timestamp', 'X-Maraqa-Nonce', 'X-Maraqa-Signature'] as $header) {
            $this->pull('nobody@nowhere.ps', ['headers' => [$header => null]])->assertUnauthorized()->assertExactJson(self::REFUSED);
        }

        // Signed, and still not what the contract says.
        foreach ([['nonce' => 'short'], ['nonce' => str_repeat('A', 32)], ['nonce' => str_repeat('a', 5000)], ['timestamp' => 'now'], ['timestamp' => now()->timestamp.'.0']] as $override) {
            $this->pull('nobody@nowhere.ps', $override)->assertUnauthorized()->assertExactJson(self::REFUSED);
        }
    }

    public function test_only_the_allowed_addresses_may_ask(): void
    {
        $this->pull('nobody@nowhere.ps', ['server' => ['REMOTE_ADDR' => '198.51.100.7']])->assertOk();
        $this->pull('nobody@nowhere.ps', ['server' => ['REMOTE_ADDR' => '203.0.113.9']])->assertForbidden()->assertExactJson(['message' => 'Forbidden']);

        // No list: nobody.
        config(['services.roundcube.allowed_ips' => null]);
        $this->pull('nobody@nowhere.ps')->assertForbidden();
    }

    /**
     * Behind nginx everyone seems to come from 127.0.0.1: the real address is what counts, and a
     * made-up header changes nothing.
     */
    public function test_the_address_behind_the_trusted_proxy_is_the_one_checked(): void
    {
        config(['trustedproxy.proxies' => '127.0.0.1']);

        $from = fn (string $forwardedFor, string $peer = '127.0.0.1') => $this->pull('nobody@nowhere.ps', ['server' => ['REMOTE_ADDR' => $peer, 'HTTP_X_FORWARDED_FOR' => $forwardedFor]])->status();

        $this->assertSame(403, $from('203.0.113.9'));
        $this->assertSame(403, $from('127.0.0.1, 203.0.113.9'));
        $this->assertSame(403, $from('198.51.100.7', '203.0.113.9'));
        $this->assertSame(200, $from('198.51.100.7'));
        $this->assertSame(200, $from('127.0.0.1'));
    }

    public function test_without_a_secret_there_is_no_such_page(): void
    {
        foreach ([null, ''] as $secret) {
            config(['services.roundcube.secret' => $secret]);

            $this->pull('nobody@nowhere.ps', ['secret' => ''])->assertNotFound()->assertExactJson(['message' => 'Not Found']);
        }
    }

    public function test_a_signed_request_without_a_mailbox_is_422(): void
    {
        foreach (['{}', '', 'not json', '{"mailbox":""}', '{"mailbox":["shadi@mazayaco.ps"]}', '{"mailbox":"'.str_repeat('a', 300).'@mazayaco.ps"}'] as $body) {
            $this->pull('', ['body' => $body])->assertUnprocessable()->assertJsonValidationErrorFor('mailbox');
        }

        // What follows the path is not signed, so it is not read.
        $this->pull('', ['body' => '{}', 'query' => '?mailbox=shadi@mazayaco.ps'])->assertUnprocessable();
    }

    public function test_too_many_requests_are_refused(): void
    {
        // Counted by mailbox, however it is written, and only when the request was really signed.
        for ($i = 0; $i < 20; $i++) {
            $this->pull('shadi@mazayaco.ps', ['secret' => 'guess'])->assertUnauthorized();
        }

        for ($i = 0; $i < 20; $i++) {
            $this->pull($i % 2 ? 'shadi@mazayaco.ps' : 'Shadi@Mazayaco.ps')->assertOk();
        }

        $this->pull('shadi@mazayaco.ps')->assertTooManyRequests()->assertExactJson(['message' => 'Too Many Requests']);
        $this->pull('other@mazayaco.ps')->assertOk();

        // By address: 42 so far.
        for ($i = 42; $i < 300; $i++) {
            $this->pull("person{$i}@mazayaco.ps", ['secret' => 'guess'])->assertUnauthorized();
        }

        $this->pull('other@mazayaco.ps')->assertTooManyRequests()->assertExactJson(['message' => 'Too Many Requests']);
        $this->pull('other@mazayaco.ps', ['server' => ['REMOTE_ADDR' => '198.51.100.7']])->assertOk();
    }

    /**
     * A delivery is written once, when what was delivered changed: not on every look.
     */
    public function test_a_new_signature_is_recorded_once(): void
    {
        [$company, $account, $employee] = $this->signedCompany('Mazaya', 'mazayaco.ps', 'Shadi');
        $account->update(['signature_locales' => ['ar', 'en']]);
        $this->travelTo('2026-12-20 10:00:00');

        $this->pull('shadi@mazayaco.ps')->assertOk();
        $this->travel(10)->minutes();
        $this->pull('shadi@mazayaco.ps')->assertOk();

        $this->assertSame(['2026-12-20 10:00:00', '2026-12-20 10:00:00'], $this->syncedAt($account));
        $log = SyncLog::query()->sole();
        $this->assertSame([$company->id, $account->id, SyncDirection::ROUNDCUBE_PULL, SyncStatus::SUCCESS, null], [$log->company_id, $log->account_id, $log->direction, $log->status, $log->created_by]);

        $employee->update(['mobile_phone' => '+970 599 123 456']);
        $this->assertStringContainsString('599', $this->pull('shadi@mazayaco.ps')->assertOk()->json('identities.0.html'));
        $this->pull('shadi@mazayaco.ps')->assertOk();

        $this->assertSame(['2026-12-20 10:10:00', '2026-12-20 10:10:00'], $this->syncedAt($account));
        $this->assertSame(2, SyncLog::query()->count());
    }

    public function test_refusals_are_audited_once_a_minute_for_each_reason(): void
    {
        $refuse = function (): void {
            $nonce = bin2hex(random_bytes(16));
            $this->pull('nobody@nowhere.ps', ['server' => ['REMOTE_ADDR' => '203.0.113.9']]);
            $this->pull('nobody@nowhere.ps', ['headers' => ['X-Maraqa-Nonce' => null]]);
            $this->pull('nobody@nowhere.ps', ['timestamp' => now()->timestamp - 300]);
            $this->pull('nobody@nowhere.ps', ['secret' => 'guess']);
            $this->pull('nobody@nowhere.ps', ['nonce' => $nonce]);
            $this->pull('nobody@nowhere.ps', ['nonce' => $nonce]);
        };
        $events = fn () => Activity::query()->where('log_name', 'Roundcube')->orderBy('id')->pluck('event')->all();
        $reasons = ['roundcube-refused-address', 'roundcube-refused-headers', 'roundcube-refused-time', 'roundcube-refused-signature', 'roundcube-refused-repeated'];

        $refuse();
        $refuse();
        $this->assertSame($reasons, $events());

        $this->travel(61)->seconds();
        $refuse();
        $this->assertSame([...$reasons, ...$reasons], $events());

        // Read in plain words by whoever sees the settings' entries, and by nobody else.
        $this->actingAs($this->superAdmin())->get($this->siteUrl('/ar/admin/activity-log?filter[log_name]=Roundcube'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('table.meta.total', 10)
                ->where('table.data', fn ($rows) => collect($rows)->every(fn ($row) => preg_match('/\p{Arabic}/u', $row['event_label']) === 1)
                    && collect($rows)->contains(fn ($row) => $row['changes'] === [['key' => 'address', 'old' => null, 'new' => '203.0.113.9']])));
        $this->actingAs($this->companyAdmin($this->makeCompany()))->get($this->siteUrl('/ar/admin/activity-log?filter[log_name]=Roundcube'))
            ->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 0));
    }

    /**
     * Even in debug mode, and even when the platform itself breaks.
     */
    public function test_the_secret_is_never_written_or_answered(): void
    {
        $this->signedCompany('Mazaya', 'mazayaco.ps', 'Shadi');
        config(['app.debug' => true]);
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message.' '.collect($event->context)->filter(fn ($value) => is_scalar($value) || $value instanceof \Stringable)->map(fn ($value) => (string) $value)->implode(' ');
        });

        $answers = [
            $this->pull('shadi@mazayaco.ps')->assertOk(),
            $this->pull('shadi@mazayaco.ps', ['secret' => 'guess'])->assertUnauthorized(),
            $this->pull('shadi@mazayaco.ps', ['server' => ['REMOTE_ADDR' => '203.0.113.9']])->assertForbidden(),
            $this->pull('', ['body' => '{}'])->assertUnprocessable(),
        ];

        $this->mock(RoundcubeIdentityService::class)->shouldReceive('pull')->andThrow(new RuntimeException('SQL and file names'));
        $answers[] = $this->pull('shadi@mazayaco.ps')->assertStatus(500)->assertExactJson(['message' => 'Server Error']);

        $this->assertNotEmpty($logged);
        $written = [...$logged, Activity::query()->get()->toJson(), SyncLog::query()->get()->toJson()];

        foreach ([...array_map(fn (TestResponse $response) => $response->getContent().$response->headers, $answers), ...$written] as $text) {
            $this->assertStringNotContainsString(substr(self::SECRET, 0, 12), $text);
        }

        foreach ($answers as $response) {
            $this->assertStringNotContainsString('"trace"', (string) $response->getContent());
        }
    }

    /**
     * The example in docs/roundcube-api.md is what the platform accepts, byte for byte.
     */
    public function test_the_worked_example_in_the_documentation_is_right(): void
    {
        $doc = str_replace("\r\n", "\n", (string) file_get_contents(base_path('docs/roundcube-api.md')));
        $body = '{"mailbox":"name@example.com"}';
        $headers = [
            'X-Maraqa-Timestamp' => '1800000000',
            'X-Maraqa-Nonce' => '00112233445566778899aabbccddeeff',
            'X-Maraqa-Signature' => '35a2b9c0f34d405b287ef46563a9fff2bc1072f056de16184c5ddde660b22a47',
        ];
        $signed = "POST\n/api/v1/roundcube/identity\n1800000000\n00112233445566778899aabbccddeeff\nf07d4cc16b0793df1f30ef285d0ee159a5de998149e8256ffe55ceb08dd5c971";

        $this->assertSame($headers['X-Maraqa-Signature'], hash_hmac('sha256', $signed, self::SECRET));

        foreach ([self::SECRET, $body, $signed, ...array_map(fn (string $name, string $value) => "{$name}: {$value}", array_keys($headers), $headers)] as $text) {
            $this->assertStringContainsString($text, $doc);
        }

        $this->travelTo('@1800000000');
        $this->pull('', ['body' => $body, 'headers' => $headers])->assertOk()->assertExactJson(['managed' => false]);
    }

    public function test_the_list_says_whether_the_signature_reached_the_mail(): void
    {
        [$company, $account, $employee] = $this->signedCompany('Mazaya', 'mazayaco.ps', 'Shadi');
        $admin = $this->companyAdmin($company);
        $list = fn () => $this->actingAs($admin)->get($this->siteUrl('/ar/admin/signatures'))->assertOk()->viewData('page')['props'];
        $deliveredAt = fn () => $list()['table']['data'][0]['delivered_at'];

        $this->assertTrue($list()['roundcube']);
        $this->assertNull($deliveredAt());

        $this->travelTo('2026-12-20 10:00:00');
        $this->pull('shadi@mazayaco.ps')->assertOk();
        $this->assertSame('2026-12-20 10:00', $deliveredAt());

        // A change since then has not reached it yet, nor has a language added later.
        $employee->update(['mobile_phone' => '+970 599 123 456']);
        $this->assertNull($deliveredAt());
        $this->pull('shadi@mazayaco.ps')->assertOk();
        $this->assertNotNull($deliveredAt());
        $account->update(['signature_locales' => ['ar', 'en']]);
        $this->assertNull($deliveredAt());

        // While the plugin is not set up nothing is said about it.
        config(['services.roundcube.secret' => null]);
        $this->assertFalse($list()['roundcube']);
    }

    public function test_the_command_prints_a_new_secret_and_what_to_paste(): void
    {
        $this->assertSame(0, Artisan::call('roundcube:secret'));
        $output = Artisan::output();

        $this->assertSame(1, preg_match('/^ROUNDCUBE_SECRET=([0-9a-f]{64})\s*$/m', $output, $match));
        $this->assertStringContainsString("\$config['maraqa_identity_manager_secret'] = '{$match[1]}';", $output);

        Artisan::call('roundcube:secret');
        $this->assertStringNotContainsString($match[1], Artisan::output());

        // Empty in the example: a placeholder would be a secret everyone knows.
        $example = (string) file_get_contents(base_path('.env.production.example'));
        $this->assertMatchesRegularExpression('/^ROUNDCUBE_SECRET=\R/m', $example);
        $this->assertMatchesRegularExpression('/^ROUNDCUBE_ALLOWED_IPS=127\.0\.0\.1/m', $example);
    }

    /**
     * A request as the plugin sends it. $override: what is signed (`method`, `path`, `timestamp`,
     * `nonce`, `body`, `secret`), or what is sent instead (`sent_body`, `headers`, `query`, `server`).
     *
     * @param  array<string, mixed>  $override
     */
    private function pull(string $mailbox, array $override = []): TestResponse
    {
        $body = $override['body'] ?? json_encode(['mailbox' => $mailbox], JSON_UNESCAPED_UNICODE);
        $timestamp = (string) ($override['timestamp'] ?? now()->timestamp);
        $nonce = $override['nonce'] ?? bin2hex(random_bytes(16));
        $signed = implode("\n", [$override['method'] ?? 'POST', $override['path'] ?? self::PATH, $timestamp, $nonce, hash('sha256', $body)]);

        $headers = array_filter([
            'X-Maraqa-Timestamp' => $timestamp,
            'X-Maraqa-Nonce' => $nonce,
            'X-Maraqa-Signature' => hash_hmac('sha256', $signed, $override['secret'] ?? self::SECRET),
            ...$override['headers'] ?? [],
        ], fn (?string $value) => $value !== null);

        // Nobody is signed in, whoever opened a page before in the same test.
        auth()->forgetGuards();

        // No Accept header on purpose: the answer is JSON whatever the plugin forgets.
        return $this->call('POST', $this->siteUrl(self::PATH).($override['query'] ?? ''), server: [
            ...$this->transformHeadersToServerVars(['Content-Type' => 'application/json', ...$headers]),
            ...$override['server'] ?? [],
        ], content: $override['sent_body'] ?? $body);
    }

    /**
     * @return list<string|null>
     */
    private function syncedAt(Account $account): array
    {
        return $account->signatures()->orderBy('locale')->get()->map(fn (Signature $signature) => $signature->roundcube_synced_at?->format('Y-m-d H:i:s'))->all();
    }

    /**
     * A company whose one employee has a mail account and a published signature.
     *
     * @param  array<string, mixed>  $template
     * @return array{0: Company, 1: Account, 2: Employee}
     */
    private function signedCompany(string $name, string $domain, string $firstName, array $template = []): array
    {
        $company = $this->makeCompany($name);
        $employee = $this->makeEmployee($company, $firstName, 'Maraqa');
        $employee->translateOrNew('ar')->fill(['first_name' => 'شادي', 'last_name' => 'مرقة']);
        $employee->save();
        $account = $this->makeAccount($this->makeDomain($company, $domain), strtolower($firstName), ['employee_id' => $employee->id]);
        $template = $this->makeTemplate($company, 'Internal name', $template);
        $company->update(['signature_template_id' => $template->id]);
        $template->publish($this->superAdmin());

        return [$company, $account, $employee];
    }
}
