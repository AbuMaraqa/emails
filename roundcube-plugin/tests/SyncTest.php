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

        $this->assertTrue($this->sync()->restore());
        $this->assertEquals($before, rcube_user::$identities);
        $this->assertSame(['skin' => 'elastic'], (new rcube_user(1))->get_prefs());
        $this->assertFalse($this->sync()->restore());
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
