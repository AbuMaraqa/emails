<?php

use PHPUnit\Framework\TestCase;

class SyncTest extends TestCase
{
    const MAILBOX = 'name@example.com';

    protected function setUp(): void
    {
        rcube_user::$preferences = [1 => serialize(['skin' => 'elastic'])];
        rcube_user::$identities  = [
            1 => $this->row(1, 1, self::MAILBOX, ['name' => 'Old name', 'signature' => 'Old signature', 'standard' => 1]),
            2 => $this->row(2, 1, 'alias@example.com', ['name' => 'Alias', 'signature' => 'Mine']),
            3 => $this->row(3, 2, self::MAILBOX, ['name' => 'Another user', 'signature' => 'Theirs', 'standard' => 1]),
        ];
        rcube_user::$writes = [];
        rcube_user::$broken = [];
    }

    public function testOneLanguageGoesToTheIdentityTheEmployeeHas()
    {
        $this->apply(['ar' => 'A1']);

        $this->assertSame('Name ar', $this->identity(1)['name']);
        $this->assertSame('Company ar', $this->identity(1)['organization']);
        $this->assertSame('<p>A1</p>', $this->identity(1)['signature']);
        $this->assertSame(1, $this->identity(1)['html_signature']);
        $this->assertCount(3, rcube_user::$identities);
    }

    public function testOtherIdentitiesAndOtherUsersAreNotTouched()
    {
        $before = rcube_user::$identities;

        $this->apply(['ar' => 'A1', 'en' => 'E1'], true);
        $this->apply(['en' => 'E2'], true);
        $this->apply(null);

        $this->assertSame($before[2], $this->identity(2));
        $this->assertSame($before[3], $this->identity(3));
    }

    public function testTwoLanguagesAddASecondIdentityOnce()
    {
        $this->apply(['ar' => 'A1', 'en' => 'E1']);
        $this->apply(['ar' => 'A2', 'en' => 'E2']);

        $this->assertCount(4, rcube_user::$identities);
        $this->assertSame('<p>A2</p>', $this->identity(1)['signature']);
        $this->assertSame('<p>E2</p>', $this->identity(4)['signature']);
        $this->assertSame(self::MAILBOX, $this->identity(4)['email']);
        $this->assertSame([1, 0], [$this->identity(1)['standard'], $this->identity(4)['standard']]);
    }

    public function testTheSecondIdentityIsKnownByItsIdNotItsName()
    {
        $this->apply(['ar' => 'A1', 'en' => 'E1']);
        rcube_user::$identities[4]['name'] = 'Renamed by hand';
        $this->apply(['ar' => 'A1', 'en' => 'E2']);

        $this->assertCount(4, rcube_user::$identities);
        $this->assertSame('Name en', $this->identity(4)['name']);
    }

    public function testNothingIsWrittenWhenNothingChanged()
    {
        $this->apply(['ar' => 'A1', 'en' => 'E1']);
        rcube_user::$writes = [];
        $this->apply(['ar' => 'A1', 'en' => 'E1']);

        $this->assertSame([], rcube_user::$writes);
    }

    public function testANewNameArrivesWithTheSameSignature()
    {
        $this->apply(['ar' => 'A1']);
        $answer = $this->answer(['ar' => 'A1'], false);
        $answer['identities'][0]['name'] = 'New name';
        $this->sync()->apply($answer);

        $this->assertSame('New name', $this->identity(1)['name']);
    }

    public function testAnEditByHandStaysUntilSomethingNewIsPublished()
    {
        $this->apply(['ar' => 'A1']);
        rcube_user::$identities[1]['signature'] = 'By hand';

        $this->apply(['ar' => 'A1']);
        $this->assertSame('By hand', $this->identity(1)['signature']);

        $this->apply(['ar' => 'A2']);
        $this->assertSame('<p>A2</p>', $this->identity(1)['signature']);
    }

    public function testAnEditOfALockedIdentityIsPutRight()
    {
        $this->apply(['ar' => 'A1'], true);
        rcube_user::$identities[1]['signature'] = 'By hand';
        $this->apply(['ar' => 'A1'], true);

        $this->assertSame('<p>A1</p>', $this->identity(1)['signature']);
    }

    public function testARemovedIdentityComesBackOnlyWithSomethingNewOrWhenLocked()
    {
        $this->apply(['ar' => 'A1', 'en' => 'E1']);
        unset(rcube_user::$identities[4]);

        $this->apply(['ar' => 'A1', 'en' => 'E1']);
        $this->assertCount(3, rcube_user::$identities);

        $this->apply(['ar' => 'A1', 'en' => 'E2']);
        $this->assertCount(4, rcube_user::$identities);
        unset(rcube_user::$identities[4]);

        $this->apply(['ar' => 'A1', 'en' => 'E2'], true);
        $this->assertCount(4, rcube_user::$identities);
    }

    public function testARemovedLanguageRemovesOnlyWhatThePluginAdded()
    {
        $this->apply(['ar' => 'A1', 'en' => 'E1']);
        $this->apply(['ar' => 'A1']);

        $this->assertSame([1, 2, 3], array_keys(rcube_user::$identities));
    }

    public function testTheEmployeesOwnIdentityTakesTheLanguageThatIsLeft()
    {
        $this->apply(['ar' => 'A1', 'en' => 'E1']);
        $this->apply(['en' => 'E1']);

        $this->assertSame([1, 2, 3], array_keys(rcube_user::$identities));
        $this->assertSame('<p>E1</p>', $this->identity(1)['signature']);
        $this->assertSame(1, $this->identity(1)['standard']);
    }

    public function testTheDefaultFollowsThePlatformButNotOverTheEmployeesChoice()
    {
        $this->apply(['ar' => 'A1', 'en' => 'E1']);
        $this->apply(['en' => 'E1', 'ar' => 'A1']);
        $this->assertSame(1, $this->identity(4)['standard']);

        // The employee prefers the other one, and nothing changed on the platform.
        (new rcube_user(1))->set_default(1);
        $this->apply(['en' => 'E1', 'ar' => 'A1']);
        $this->assertSame(1, $this->identity(1)['standard']);
    }

    public function testAForeignDefaultIdentityStaysTheDefault()
    {
        (new rcube_user(1))->set_default(2);
        $this->apply(['ar' => 'A1', 'en' => 'E1']);
        $this->apply(['en' => 'E1', 'ar' => 'A1']);

        $this->assertSame(1, $this->identity(2)['standard']);
    }

    public function testTheDefaultMovesWhenItsIdentityLeaves()
    {
        $this->apply(['ar' => 'A1', 'en' => 'E1']);
        (new rcube_user(1))->set_default(4);
        $this->apply(['ar' => 'A1']);

        $this->assertSame(1, $this->identity(1)['standard']);
    }

    public function testAUserWithoutAnIdentityForTheMailboxGetsOne()
    {
        unset(rcube_user::$identities[1]);
        $this->apply(['ar' => 'A1']);

        $this->assertSame(self::MAILBOX, $this->identity(4)['email']);
        $this->assertSame('<p>A1</p>', $this->identity(4)['signature']);
    }

    public function testAnIdentityGivenAnotherAddressIsLetGo()
    {
        $this->apply(['ar' => 'A1', 'en' => 'E1']);
        rcube_user::$identities[4]['email'] = 'alias@example.com';
        $this->apply(['ar' => 'A2']);

        $this->assertSame('<p>E1</p>', $this->identity(4)['signature']);
    }

    public function testStoppingLeavesTheSignatureAndUnlocks()
    {
        $this->apply(['ar' => 'A1'], true);
        $this->assertNotNull($this->sync()->locked(1));

        $this->apply(null);
        $this->assertNull($this->sync()->locked(1));
        $this->assertSame('<p>A1</p>', $this->identity(1)['signature']);
        $this->assertFalse((new rcube_user(1))->get_prefs()[maraqa_identity_sync::STATE]['managed']);
    }

    public function testAMailboxThatWasNeverManagedGetsNoState()
    {
        $this->apply(null);

        $this->assertSame([], rcube_user::$writes);
    }

    public function testOnlyTheMailboxsManagedIdentitiesAreLocked()
    {
        $this->apply(['ar' => 'A1'], true);

        $this->assertNotNull($this->sync()->locked(1));
        $this->assertNull($this->sync()->locked(2));
        $this->assertNull($this->sync()->locked(3));
        $this->assertNull($this->sync()->locked(0));
    }

    public function testScriptsAreRemoved()
    {
        $this->apply(['ar' => 'A<script>alert(1)</script>1']);

        $this->assertSame('<p>A1</p>', $this->identity(1)['signature']);
    }

    public function testRestorePutsBackTheFirstNameAndSignature()
    {
        $before = rcube_user::$identities;

        $this->apply(['ar' => 'A1', 'en' => 'E1'], true);
        $this->apply(['en' => 'E2', 'ar' => 'A2'], true);

        $this->assertSame(['restored' => 1, 'unknown' => 0], $this->sync()->restore());
        $this->assertEquals($before, rcube_user::$identities);
        $this->assertSame(['skin' => 'elastic'], (new rcube_user(1))->get_prefs());
        $this->assertNull($this->sync()->restore());
    }

    /**
     * The state holds the only copy of the old signature: it goes only after everything is back.
     */
    public function testARestoreThatFailsKeepsTheBackupAndCanBeRepeated()
    {
        $before = rcube_user::$identities;
        $this->apply(['ar' => 'A1', 'en' => 'E1']);

        foreach (['update', 'delete'] as $write) {
            rcube_user::$broken = [$write];

            try {
                $this->sync()->restore();
                $this->fail("No exception: $write");
            }
            catch (RuntimeException $e) {
                $this->assertSame('Old signature', $this->state()['original'][1]['signature'], $write);
            }
        }

        rcube_user::$broken = [];
        $this->sync()->restore();
        $this->assertEquals($before, rcube_user::$identities);
    }

    public function testARestoreThatCannotForgetSaysSo()
    {
        $this->apply(['ar' => 'A1']);
        rcube_user::$broken = ['prefs'];

        $this->expectException(RuntimeException::class);
        $this->sync()->restore();
    }

    /**
     * Roundcube writes all the preferences at once: a slow request can put back those from before us.
     */
    public function testALostStateMakesNoSecondIdentityAndInventsNoBackup()
    {
        $this->apply(['ar' => 'A1', 'en' => 'E1']);
        $this->loseState();
        $this->apply(['ar' => 'A1', 'en' => 'E1']);

        $this->assertSame([1, 2, 3, 4], array_keys(rcube_user::$identities));
        $this->assertSame(['locale' => 'ar', 'created' => false], $this->state()['identities'][1]);
        $this->assertSame(['locale' => 'en', 'created' => true], $this->state()['identities'][4]);

        // Our own signature is not what the employee had before.
        $this->apply(['ar' => 'A2', 'en' => 'E2']);
        $this->assertSame(['restored' => 0, 'unknown' => 1], $this->sync()->restore());
        $this->assertSame('<p>A2</p>', $this->identity(1)['signature']);
        $this->assertSame([1, 2, 3], array_keys(rcube_user::$identities));
    }

    public function testALostStateWithTheFirstIdentityChangedByHandStillMakesNoSecondOne()
    {
        $this->apply(['ar' => 'A1', 'en' => 'E1']);
        rcube_user::$identities[1]['signature'] = 'By hand';
        $this->loseState();
        $this->apply(['ar' => 'A1', 'en' => 'E1']);

        $this->assertSame([1, 2, 3, 4], array_keys(rcube_user::$identities));
        $this->assertFalse($this->state()['identities'][1]['created']);
        $this->assertSame('By hand', $this->state()['original'][1]['signature']);
    }

    public function testStateThatCannotBeSavedLeavesNoIdentityBehind()
    {
        unset(rcube_user::$identities[1]);
        $before             = rcube_user::$identities;
        rcube_user::$broken = ['prefs'];

        for ($i = 0; $i < 3; $i++) {
            try {
                $this->apply(['ar' => 'A1']);
                $this->fail('No exception');
            }
            catch (RuntimeException $e) {
                $this->assertSame($before, rcube_user::$identities);
            }
        }
    }

    public function testNothingIsChangedBeforeTheOriginalIsReallySaved()
    {
        rcube_user::$broken = ['prefs'];

        try {
            $this->apply(['ar' => 'A1']);
            $this->fail('No exception');
        }
        catch (RuntimeException $e) {
            $this->assertSame('Old signature', $this->identity(1)['signature']);
        }
    }

    public function testSavingKeepsWhatAnotherRequestSavedMeanwhile()
    {
        $user = new rcube_user(1);
        $sync = new maraqa_identity_sync($user, self::MAILBOX);
        $user->get_prefs();
        rcube_user::$preferences[1] = serialize(['skin' => 'elastic', 'layout' => 'list']);
        $sync->apply($this->answer(['ar' => 'A1'], false));

        $this->assertSame('list', (new rcube_user(1))->get_prefs()['layout']);
    }

    public function testWhileLockedTheDefaultIsPutBack()
    {
        $this->apply(['ar' => 'A1', 'en' => 'E1'], true);

        foreach ([4, 2] as $chosen) {
            (new rcube_user(1))->set_default($chosen);
            $this->apply(['ar' => 'A1', 'en' => 'E1'], true);
            $this->assertSame(1, $this->identity(1)['standard'], "From $chosen");
        }

        // Not locked: the employee's choice.
        $this->apply(['ar' => 'A1', 'en' => 'E1']);
        (new rcube_user(1))->set_default(2);
        $this->apply(['ar' => 'A1', 'en' => 'E1']);
        $this->assertSame(1, $this->identity(2)['standard']);
    }

    public function testTagsThatReachBeyondTheSignatureAreRemoved()
    {
        $this->apply(['ar' => 'A<link rel="stylesheet" href="https://x.test/a.css"><STYLE>p{color:red}</STYLE><meta charset="x"/><base href="https://x.test">1']);

        $this->assertSame('<p>A1</p>', $this->identity(1)['signature']);
    }

    public function testTheOriginalIsSavedBeforeTheFirstChange()
    {
        $this->apply(['ar' => 'A1']);

        $this->assertSame(['prefs', 'update 1'], array_slice(rcube_user::$writes, 0, 2));
    }

    public function testAnotherRequestInTheMiddleOfItIsEnough()
    {
        $file = fopen(sys_get_temp_dir() . '/RCMTEMPmaraqa1', 'c');
        flock($file, LOCK_EX);
        $this->apply(['ar' => 'A1']);
        flock($file, LOCK_UN);

        $this->assertSame([], rcube_user::$writes);
    }

    private function state()
    {
        return (new rcube_user(1))->get_prefs()[maraqa_identity_sync::STATE];
    }

    private function loseState()
    {
        rcube_user::$preferences[1] = serialize(['skin' => 'elastic']);
    }

    private function apply($html, $locked = false)
    {
        $this->sync()->apply($html === null ? ['managed' => false] : $this->answer($html, $locked));
    }

    private function sync()
    {
        return new maraqa_identity_sync(new rcube_user(1), self::MAILBOX, sys_get_temp_dir());
    }

    private function answer($html, $locked)
    {
        $identities = [];

        foreach ($html as $locale => $text) {
            $identities[] = [
                'locale'       => $locale,
                'name'         => "Name $locale",
                'organization' => "Company $locale",
                'html'         => "<p>$text</p>",
                'hash'         => hash('sha256', "<p>$text</p>"),
            ];
        }

        return ['managed' => true, 'locked' => $locked, 'identities' => $identities];
    }

    private function identity($id)
    {
        return rcube_user::$identities[$id];
    }

    private function row($id, $user, $email, $fields)
    {
        return $fields + [
            'identity_id' => $id, 'user_id' => $user, 'email' => $email, 'organization' => '', 'bcc' => '',
            'html_signature' => 0, 'standard' => 0,
        ];
    }
}
