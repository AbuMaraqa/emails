<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The plugin's hooks with nobody at the platform's address: what it does without an answer, and what
 * it does with the state of an earlier one.
 */
class PluginTest extends TestCase
{
    const SECRET = 'the-secret';

    private $plugin;

    protected function setUp(): void
    {
        $identity = ['user_id' => 1, 'email' => 'name@example.com', 'organization' => 'Company', 'html_signature' => 1, 'standard' => 1];

        rcube_user::$identities = [
            1 => ['identity_id' => 1, 'name' => 'Name', 'signature' => '<p>Signature</p>'] + $identity,
            2 => ['identity_id' => 2, 'name' => 'Alias', 'signature' => 'Mine', 'email' => 'alias@example.com', 'standard' => 0] + $identity,
        ];
        rcube_user::$preferences = [];
        rcube_user::$writes      = [];
        rcube_user::$broken      = [];
        rcube::$errors           = [];
        $_SESSION                = [];
    }

    #[DataProvider('switchedOff')]
    public function testDoesNothingWhenSwitchedOff($config)
    {
        $this->start($config, ['managed' => true, 'locked' => true]);

        $this->assertSame(['action' => ''], $this->plugin->ready(['action' => '']));
        $this->assertSame([], $_SESSION);
        $this->assertSame([], rcube::$errors);
        $this->assertNull(rcube::$instance->config->get('htmleditor'));
        $this->assertSame(['id' => 1, 'record' => ['name' => 'X']], $this->plugin->identity_update(['id' => 1, 'record' => ['name' => 'X']]));
    }

    public static function switchedOff()
    {
        return [
            'no address'      => [['maraqa_identity_manager_url' => '']],
            'no secret'       => [['maraqa_identity_manager_secret' => '']],
            'secret missing'  => [['maraqa_identity_manager_secret' => null]],
            'not in the list' => [['maraqa_identity_manager_only' => ['other@example.com']]],
            'no list'         => [['maraqa_identity_manager_only' => null]],
            'empty list'      => [['maraqa_identity_manager_only' => []]],
            'empty name'      => [['maraqa_identity_manager_only' => ['']]],
            'empty text'      => [['maraqa_identity_manager_only' => '']],
        ];
    }

    public function testTheTrialListIgnoresCapitals()
    {
        $config = new rcube_config([
            'maraqa_identity_manager_url' => 'https://x.test/y', 'maraqa_identity_manager_secret' => 's',
            'maraqa_identity_manager_only' => [' Name@Example.com '],
        ]);

        $this->assertTrue(maraqa_identity_manager::covers($config, 'name@example.com'));
        $this->assertFalse(maraqa_identity_manager::covers($config, 'other@example.com'));
    }

    public function testEveryoneOnlyWhenTheListSaysSo()
    {
        foreach (['*', ['*'], ['other@example.com', ' * ']] as $only) {
            $config = new rcube_config([
                'maraqa_identity_manager_url' => 'https://x.test/y', 'maraqa_identity_manager_secret' => 's',
                'maraqa_identity_manager_only' => $only,
            ]);

            $this->assertTrue(maraqa_identity_manager::covers($config, 'name@example.com'));
        }
    }

    public function testTheMailboxIsAFullAddressInLowerCase()
    {
        $user = new rcube_user(1);

        $user->data = ['username' => 'Name@Example.COM'];
        $this->assertSame('name@example.com', maraqa_identity_manager::mailbox($user));

        $user->data = ['username' => 'name', 'domain' => 'example.com'];
        $this->assertSame('name@example.com', maraqa_identity_manager::mailbox($user));

        $user->data = ['username' => 'name', 'domain' => 'localhost'];
        $this->assertNull(maraqa_identity_manager::mailbox($user));
    }

    public function testAFailureIsLoggedWithoutTheSecretAndNotRepeatedSoon()
    {
        $this->start(['maraqa_identity_manager_url' => 'http://127.0.0.1:1/' . self::SECRET]);
        $this->plugin->login_after([]);

        $this->assertCount(1, rcube::$errors);
        $this->assertStringContainsString('No answer', rcube::$errors[0]);
        $this->assertStringNotContainsString(self::SECRET, rcube::$errors[0]);
        $this->assertTrue($_SESSION[maraqa_identity_manager::STATE]['failed']);

        $this->plugin->ready(['action' => 'compose']);
        $this->assertCount(1, rcube::$errors);

        $_SESSION[maraqa_identity_manager::STATE]['time'] -= 601;
        $this->plugin->ready(['action' => '']);
        $this->assertCount(1, rcube::$errors);

        $this->plugin->ready(['action' => 'compose']);
        $this->assertCount(2, rcube::$errors);
    }

    public function testTheFirstPageAsksWhenTheSignInWasNotSeen()
    {
        $this->start();
        $this->plugin->ready(['action' => '']);

        $this->assertCount(1, rcube::$errors);
    }

    public function testBackgroundRequestsNeverWaitForThePlatform()
    {
        $this->start();

        rcube::$instance->output->ajax_call = true;
        $this->plugin->ready(['action' => 'refresh']);

        rcube::$instance->output->ajax_call = false;
        rcube::$instance->output->framed    = true;
        $this->plugin->ready(['action' => 'preview']);

        $this->assertSame([], rcube::$errors);
    }

    public function testAMistakeInTheConfigurationFileStopsNothing()
    {
        $level = ob_get_level();

        $this->start(['load_config_stub' => function () {
            ob_start();
            throw new ParseError('syntax error');
        }]);

        $this->assertSame(['x' => 1], $this->plugin->login_after(['x' => 1]));
        $this->assertStringContainsString('ParseError', rcube::$errors[0]);
        $this->assertSame($level, ob_get_level());
    }

    /**
     * A secret without its quotes is in PHP's own message: only the kind of mistake is written.
     */
    public function testAMistakeInTheConfigurationFileNeverShowsTheSecret()
    {
        $mistakes = [
            function () { throw new Error('Undefined constant "' . self::SECRET . '"'); },
            function () { trigger_error('Use of undefined constant ' . self::SECRET, E_USER_WARNING); },
        ];

        foreach ($mistakes as $mistake) {
            rcube::$errors = $_SESSION = [];

            // Three requests of one session.
            for ($i = 0; $i < 3; $i++) {
                $this->start(['load_config_stub' => $mistake]);
                // As Roundcube sets it: PHPUnit lowers it while a test runs.
                $level = error_reporting(E_ALL & ~E_NOTICE);
                $this->plugin->ready(['action' => '']);
                error_reporting($level);
            }

            $this->assertCount(1, rcube::$errors);
            $this->assertStringNotContainsString(self::SECRET, rcube::$errors[0]);
            $this->assertArrayNotHasKey(maraqa_identity_manager::STATE, $_SESSION);
        }
    }

    #[DataProvider('htmlChoices')]
    public function testComposesInHtmlOnlyForManagedUsersWhoNeverChose($config, $state, $prefs, $expected)
    {
        $this->start($config, $state, $prefs);
        $_SESSION[maraqa_identity_manager::STATE] = ['time' => time(), 'failed' => false];
        $this->plugin->ready(['action' => 'compose']);

        $this->assertSame($expected, rcube::$instance->config->get('htmleditor'));
        $this->assertSame([], rcube_user::$writes);
    }

    public static function htmlChoices()
    {
        $managed = ['managed' => true];

        return [
            'managed'         => [['htmleditor' => 0], $managed, [], 1],
            'chose never'     => [['htmleditor' => 0], $managed, ['htmleditor' => 0], 0],
            'let go'          => [['htmleditor' => 0], ['managed' => false], [], 1],
            'let go, never'   => [['htmleditor' => 0], ['managed' => false], ['htmleditor' => 0], 0],
            'never managed'   => [['htmleditor' => 0], null, [], 0],
            'switched off'    => [['htmleditor' => 0, 'maraqa_identity_manager_html_compose' => false], $managed, [], 0],
            'fixed by admin'  => [['htmleditor' => 0, 'dont_override' => ['htmleditor']], $managed, [], 0],
            'already in HTML' => [['htmleditor' => 4], $managed, [], 4],
        ];
    }

    /**
     * Let go by the platform: HTML lasts as long as the signature the plugin wrote is there in HTML.
     */
    public function testComposesInPlainTextAgainWhenTheSignatureIsGone()
    {
        $gone = [
            'plain text'      => ['html_signature' => 0],
            'empty'           => ['signature' => ''],
            'another address' => ['email' => 'alias@example.com'],
        ];

        foreach ($gone as $case => $change) {
            $this->setUp();
            rcube_user::$identities[1] = $change + rcube_user::$identities[1];
            $this->start(['htmleditor' => 0], ['managed' => false]);
            $_SESSION[maraqa_identity_manager::STATE] = ['time' => time(), 'failed' => false];
            $this->plugin->ready(['action' => 'compose']);

            $this->assertSame(0, rcube::$instance->config->get('htmleditor'), $case);
        }
    }

    public function testALockedIdentityKeepsItsFieldsWhateverIsSent()
    {
        $this->start([], ['managed' => true, 'locked' => true]);

        $saved = $this->plugin->identity_update(['id' => '1', 'record' => [
            'name' => 'Forged', 'organization' => 'Forged', 'signature' => 'Forged', 'html_signature' => 0, 'reply-to' => 'a@b.c',
        ]]);

        $this->assertEquals([
            'name' => 'Name', 'organization' => 'Company', 'signature' => '<p>Signature</p>', 'html_signature' => 1, 'reply-to' => 'a@b.c',
            'email' => 'name@example.com',
        ], $saved['record']);

        $other = ['id' => '2', 'record' => ['name' => 'New']];
        $this->assertSame($other, $this->plugin->identity_update($other));
    }

    public function testALockedIdentityKeepsItsAddress()
    {
        $this->start([], ['managed' => true, 'locked' => true]);

        $saved = $this->plugin->identity_update(['id' => 1, 'record' => ['name' => 'Name', 'email' => 'other@example.com']]);

        $this->assertSame('name@example.com', $saved['record']['email']);
    }

    public function testWhileLockedNoOtherIdentityGetsTheMailboxsAddress()
    {
        $mine  = ['record' => ['name' => 'X', 'email' => ' Name@Example.com ']];
        $other = ['record' => ['name' => 'X', 'email' => 'sales@example.com']];

        $this->start([], ['managed' => true, 'locked' => true]);
        $this->assertTrue($this->plugin->identity_create($mine)['abort']);
        $this->assertSame('lockedaddress', $this->plugin->identity_create($mine)['message']);
        $this->assertTrue($this->plugin->identity_update(['id' => 2] + $mine)['abort']);
        $this->assertSame($other, $this->plugin->identity_create($other));
        $this->assertSame(['id' => 2] + $other, $this->plugin->identity_update(['id' => 2] + $other));

        $this->start([], ['managed' => true, 'locked' => false]);
        $this->assertSame($mine, $this->plugin->identity_create($mine));
        $this->assertSame(['id' => 2] + $mine, $this->plugin->identity_update(['id' => 2] + $mine));
    }

    /**
     * A page that was open before us saves its own, older copy of all the preferences.
     */
    public function testASlowRequestDoesNotEraseTheState()
    {
        $this->start([], null, ['layout' => 'list']);
        rcube_user::$preferences[1] = serialize([maraqa_identity_manager::STATE => ['managed' => true]]);

        $saved = $this->plugin->preferences_update(['userid' => 1, 'prefs' => ['layout' => 'wide'], 'old' => ['layout' => 'list']]);
        $this->assertSame(['managed' => true], $saved['prefs'][maraqa_identity_manager::STATE]);

        // Our own save, also the one that forgets, is left as it is.
        $own = ['userid' => 1, 'prefs' => [maraqa_identity_manager::STATE => null], 'old' => []];
        $this->assertSame($own, $this->plugin->preferences_update($own));
    }

    public function testALockedIdentityIsNotDeleted()
    {
        $this->start([], ['managed' => true, 'locked' => true]);

        $this->assertTrue($this->plugin->identity_delete(['id' => '2,1'])['abort']);
        $this->assertArrayNotHasKey('abort', $this->plugin->identity_delete(['id' => '2']));
    }

    public function testTheFormOfALockedIdentityShowsTheSignatureWithoutAnEditor()
    {
        $this->start([], ['managed' => true, 'locked' => true]);

        $form = [
            'addressing' => ['content' => ['name' => [], 'email' => [], 'organization' => []]],
            'signature'  => ['name' => 'Signature', 'content' => ['signature' => [], 'html_signature' => []]],
        ];

        $locked = $this->plugin->identity_form(['form' => $form, 'record' => ['identity_id' => 1]])['form'];

        $this->assertStringContainsString('lockednote', $locked['maraqa']['content']);
        $this->assertTrue($locked['addressing']['content']['name']['disabled']);
        $this->assertTrue($locked['addressing']['content']['organization']['disabled']);
        // Not disabled: Roundcube refuses a form without an address.
        $this->assertSame(['readonly' => true], $locked['addressing']['content']['email']);
        $this->assertStringContainsString('&lt;p&gt;Signature&lt;/p&gt;', $locked['signature']['content']);

        $this->assertSame($form, $this->plugin->identity_form(['form' => $form, 'record' => ['identity_id' => 2]])['form']);
        $this->assertSame($form, $this->plugin->identity_form(['form' => $form, 'record' => null])['form']);
    }

    private function start($config = [], $state = null, $prefs = [])
    {
        if ($state !== null) {
            $prefs[maraqa_identity_manager::STATE] = $state + ['identities' => [1 => ['locale' => 'ar', 'created' => false]]];
        }

        rcube_user::$preferences[1] = serialize($prefs);

        rcube::$instance         = new rcmail();
        rcube::$instance->user   = new rcube_user(1);
        rcube::$instance->output = new rcube_output_stub();
        rcube::$instance->config = new rcube_config($config + $prefs + [
            'maraqa_identity_manager_url'    => 'http://127.0.0.1:1/x',
            'maraqa_identity_manager_secret' => self::SECRET,
            'maraqa_identity_manager_only'   => ['name@example.com'],
        ]);

        $this->plugin = new maraqa_identity_manager();
        $this->plugin->init();
    }
}
