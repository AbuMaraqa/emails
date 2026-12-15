<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ClientTest extends TestCase
{
    const SECRET = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    private static $server;
    private static $port;

    public static function setUpBeforeClass(): void
    {
        $socket     = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        $null         = ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'];
        self::$server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . self::$port, __DIR__ . '/server.php'],
            [1 => $null, 2 => $null], $pipes
        );

        for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', self::$port); $i++) {
            usleep(100000);
        }

        rcube::$instance = new rcmail();
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$server);
        proc_close(self::$server);
    }

    /**
     * The worked example of docs/roundcube-api.md, which the platform's own tests check too.
     */
    public function testSignsLikeTheWorkedExample()
    {
        $client  = new maraqa_identity_client('https://id.maraqatech.com/api/v1/roundcube/identity', self::SECRET);
        $headers = $client->sign('{"mailbox":"name@example.com"}', '1800000000', '00112233445566778899aabbccddeeff');

        $this->assertSame('1800000000', $headers['X-Maraqa-Timestamp']);
        $this->assertSame('00112233445566778899aabbccddeeff', $headers['X-Maraqa-Nonce']);
        $this->assertSame('35a2b9c0f34d405b287ef46563a9fff2bc1072f056de16184c5ddde660b22a47', $headers['X-Maraqa-Signature']);
    }

    #[DataProvider('badAddresses')]
    public function testRefusesAnAddressThatIsNotHttps($url)
    {
        $this->expectException(RuntimeException::class);

        new maraqa_identity_client($url, self::SECRET);
    }

    public static function badAddresses()
    {
        return [
            ['http://id.maraqatech.com/api'], ['id.maraqatech.com/api'], ['https://id.maraqatech.com'],
            ['https://id.maraqatech.com/api?x=1'], ['file:///etc/passwd'], ['not an address'], ['http://127.0.0.1.evil.com/x'],
        ];
    }

    public function testReadsAnAnswerWithTheDefaultIdentityFirst()
    {
        $answer = $this->read(['identities' => [$this->identity('en'), $this->identity('ar', ['is_default' => true])]]);

        $this->assertTrue($answer['managed']);
        $this->assertFalse($answer['locked']);
        $this->assertSame(['ar', 'en'], array_column($answer['identities'], 'locale'));
    }

    public function testAnUnmanagedMailboxIsJustThat()
    {
        $client = new maraqa_identity_client('https://x.test/y', self::SECRET);

        $this->assertSame(['managed' => false], $client->read('{"managed": false, "identities": 5}', 'name@example.com'));
    }

    public function testANameStaysOnOneLineAndFitsTheColumn()
    {
        $answer = $this->read(['identities' => [
            $this->identity('ar', ['is_default' => true, 'name' => "Name\r\nBcc: x@y.z", 'organization' => str_repeat('م', 200)]),
        ]]);

        $this->assertSame('Name Bcc: x@y.z', $answer['identities'][0]['name']);
        $this->assertSame(128, mb_strlen($answer['identities'][0]['organization']));
    }

    #[DataProvider('badAnswers')]
    public function testRefusesAnAnswerWithAWrongField($data)
    {
        $this->expectException(RuntimeException::class);

        $this->read($data);
    }

    public static function badAnswers()
    {
        $ar = self::identity('ar', ['is_default' => true]);

        return [
            'managed is text'       => [['managed' => 'yes']],
            'locked is missing'     => [['locked' => null]],
            'no identities'         => [['identities' => []]],
            'identities is text'    => [['identities' => 'x']],
            'an identity is text'   => [['identities' => ['x']]],
            'too many'              => [['identities' => array_fill(0, 6, $ar)]],
            'a language twice'      => [['identities' => [$ar, ['is_default' => false] + $ar]]],
            'another mailbox'       => [['identities' => [['email' => 'other@example.com'] + $ar]]],
            'no name'               => [['identities' => [['name' => ' '] + $ar]]],
            'name is a list'        => [['identities' => [['name' => ['x']] + $ar]]],
            'html is not the hash'  => [['identities' => [['html' => '<p>x</p>'] + $ar]]],
            'no html'               => [['identities' => [['html' => '', 'hash' => hash('sha256', '')] + $ar]]],
            'no default'            => [['identities' => [['is_default' => false] + $ar]]],
            'two defaults'          => [['identities' => [$ar, self::identity('en', ['is_default' => true])]]],
            'locale is a path'      => [['identities' => [['locale' => '../ar'] + $ar]]],
        ];
    }

    #[DataProvider('transports')]
    public function testAsks($curl)
    {
        $this->assertSame(['managed' => false], $this->client('/unmanaged', $curl)->pull('name@example.com'));
    }

    #[DataProvider('failures')]
    public function testEveryFailureIsAnExceptionInTime($path, $message, $curl)
    {
        $start = microtime(true);

        try {
            $this->client($path, $curl)->pull('name@example.com');
            $this->fail('No exception');
        }
        catch (RuntimeException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
            // What the installer explains to the person who runs it.
            $this->assertSame(is_numeric($message) ? (int) $message : 0, $e->getCode());
            $this->assertStringNotContainsString(self::SECRET, $e->getMessage());
        }

        $this->assertLessThan(5, microtime(true) - $start);
    }

    public static function transports()
    {
        return ['curl' => [true], 'guzzle' => [false]];
    }

    public static function failures()
    {
        $failures = [];

        foreach (self::transports() as $name => list($curl)) {
            $failures += [
                "401 $name"       => ['/status/401', '401', $curl],
                "500 $name"       => ['/status/500', '500', $curl],
                "redirect $name"  => ['/redirect', '307', $curl],
                "garbage $name"   => ['/garbage', 'not an answer', $curl],
                "large $name"     => ['/large', 'too large', $curl],
                "slow $name"      => ['/slow', '', $curl],
                "nothing $name"   => [null, '', $curl],
            ];
        }

        return $failures;
    }

    private function client($path, $curl)
    {
        $url = $path === null ? 'http://127.0.0.1:1/x' : 'http://127.0.0.1:' . self::$port . $path;

        return new class($url, self::SECRET, $curl) extends maraqa_identity_client {
            private $curl;

            public function __construct($url, $secret, $curl)
            {
                parent::__construct($url, $secret);
                $this->curl = $curl;
            }

            protected function has_curl()
            {
                return $this->curl;
            }
        };
    }

    private function read($data)
    {
        $client = new maraqa_identity_client('https://x.test/y', self::SECRET);
        $data  += ['managed' => true, 'locked' => false, 'identities' => [self::identity('ar', ['is_default' => true])]];

        return $client->read(json_encode($data), 'name@example.com');
    }

    private static function identity($locale, $fields = [])
    {
        $html = "<table><tr><td>$locale</td></tr></table>";

        return $fields + [
            'locale'       => $locale,
            'name'         => "Name $locale",
            'email'        => 'Name@example.com',
            'organization' => 'Company',
            'html'         => $html,
            'hash'         => hash('sha256', $html),
            'is_default'   => false,
        ];
    }
}
