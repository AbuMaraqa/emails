<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What install.sh does to configuration files.
 */
class InstallHelperTest extends TestCase
{
    const SECRET = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    private $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'maraqa');
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    #[DataProvider('configurations')]
    public function testTheBlockSwitchesThePluginOnAndGoesAwayWithoutATrace($before)
    {
        list($code, $on) = $this->run_helper(['block', 'on'], $before);
        $this->assertSame(0, $code);
        $this->assertSame(['archive', 'maraqa_identity_manager'], $this->load($on)['plugins']);

        // Once, however often it is asked for.
        $this->assertSame([0, $on], $this->run_helper(['block', 'on'], $on));
        $this->assertSame([0, $before], $this->run_helper(['block', 'off'], $on));
        $this->assertSame([0, $before], $this->run_helper(['block', 'off'], $before));
    }

    public static function configurations()
    {
        $start = "<?php\n\$config['plugins'] = ['archive'];";

        return [
            'as usual'               => ["$start\n"],
            'no line at the end'     => [$start],
            'a comment at the end'   => ["$start // last"],
            'a closing tag'          => ["$start\n?>\n\n"],
            'a tag that ends a line' => ["<?php \$config['plugins'] = ['archive'] ?>"],
            'from Windows'           => [str_replace("\n", "\r\n", "$start\n?>\n")],
        ];
    }

    public function testALineWrittenByHandIsNotTouched()
    {
        $this->assertSame([5, ''], $this->run_helper(['block', 'off'], "<?php\n\$config['plugins'][] = 'maraqa_identity_manager';\n"));
    }

    public function testTheListFollowsTheCommand()
    {
        $url = 'https://x.test/y';

        foreach ([
            ['trial', 'a@x.test', ['a@x.test']],
            ['add', 'b@x.test', ['a@x.test', 'b@x.test']],
            ['add', 'b@x.test', ['a@x.test', 'b@x.test']],
            ['remove', 'a@x.test', ['b@x.test']],
            ['remove', 'b@x.test', []],
            ['all', '', ['*']],
            ['add', 'c@x.test', ['*']],
            ['trial', 'a@x.test', ['a@x.test']],
        ] as list($mode, $mailbox, $only)) {
            list($code, $text) = $this->run_helper(['settings', $mode, $mailbox, $this->file, $url], self::SECRET . "\n");
            $this->assertSame(0, $code);

            $config = $this->load($text);
            $this->assertSame($only, $config['maraqa_identity_manager_only'], $mode);
            $this->assertSame(self::SECRET, $config['maraqa_identity_manager_secret']);
            $this->assertSame($url, $config['maraqa_identity_manager_url']);

            file_put_contents($this->file, $text . ($mode === 'trial' ? "\$config['maraqa_identity_manager_interval'] = 900;\n" : ''));
        }

        // What else was set stays.
        $this->assertSame(900, $config['maraqa_identity_manager_interval']);
    }

    public function testAMistakeInTheOldSettingsShowsNothingOfThem()
    {
        foreach (["\$config['maraqa_identity_manager_secret'] = " . self::SECRET . ';', "\$config['x'] = a" . self::SECRET . ';'] as $line) {
            file_put_contents($this->file, "<?php\n$line\n");

            $this->assertSame([3, ''], $this->run_helper(['secret', $this->file], ''));
        }
    }

    /**
     * @return array [exit code, everything it wrote]
     */
    private function run_helper($arguments, $input)
    {
        $process = proc_open(
            array_merge([PHP_BINARY, __DIR__ . '/../install-helper.php'], $arguments),
            [['pipe', 'r'], ['pipe', 'w'], ['redirect', 1]], $pipes
        );

        fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);

        return [proc_close($process), $output];
    }

    private function load($text)
    {
        $file = tempnam(sys_get_temp_dir(), 'maraqa');
        file_put_contents($file, $text);

        try {
            ob_start();
            include $file;
            $this->assertSame('', trim(ob_get_clean()));
        }
        finally {
            unlink($file);
        }

        return $config;
    }
}
