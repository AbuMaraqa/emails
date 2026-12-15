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
        $this->assertStringContainsString('syntax error', rcube::$errors[0]);
        $this->assertSame($level, ob_get_level());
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
            'not managed'     => [['htmleditor' => 0], ['managed' => false], [], 0],
            'switched off'    => [['htmleditor' => 0, 'maraqa_identity_manager_html_compose' => false], $managed, [], 0],
            'fixed by admin'  => [['htmleditor' => 0, 'dont_override' => ['htmleditor']], $managed, [], 0],
            'already in HTML' => [['htmleditor' => 4], $managed, [], 4],
        ];
    }

    public function testALockedIdentityKeepsItsFieldsWhateverIsSent()
    {
        $this->start([], ['managed' => true, 'locked' => true]);

        $saved = $this->plugin->identity_update(['id' => '1', 'record' => [
            'name' => 'Forged', 'organization' => 'Forged', 'signature' => 'Forged', 'html_signature' => 0, 'reply-to' => 'a@b.c',
        ]]);

        $this->assertEquals([
            'name' => 'Name', 'organization' => 'Company', 'signature' => '<p>Signature</p>', 'html_signature' => 1, 'reply-to' => 'a@b.c',
        ], $saved['record']);

        $other = ['id' => '2', 'record' => ['name' => 'New']];
        $this->assertSame($other, $this->plugin->identity_update($other));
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
        $this->assertSame([], $locked['addressing']['content']['email']);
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
        ]);

        $this->plugin = new maraqa_identity_manager();
        $this->plugin->init();
    }
}
