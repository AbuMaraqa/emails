<?php

/**
 * Puts what the platform sent into a Roundcube user's identities, and back.
 *
 * Only identities whose address is the mailbox itself are touched, through rcube_user's own methods.
 * The state is one entry in the user's preferences:
 *
 *   managed     Does the platform manage the mailbox now?
 *   locked      Are name, organization and signature closed to the employee?
 *   default     Language of the default identity
 *   identities  id => [locale, created]: created is true for one the plugin added
 *   delivered   locale => fingerprint of what was written last
 *   original    id => what the identity had before the plugin's first change
 */
class maraqa_identity_sync
{
    const STATE = 'maraqa_identity_manager';

    /** What the plugin writes, locks and puts back. */
    const FIELDS = ['name', 'organization', 'signature', 'html_signature'];

    private $user;
    private $mailbox;
    private $temp_dir;

    /**
     * @param rcube_user  $user
     * @param string      $mailbox  The user's address in lower case
     * @param string|null $temp_dir Roundcube's folder for temporary files
     */
    public function __construct($user, $mailbox, $temp_dir = null)
    {
        $this->user     = $user;
        $this->mailbox  = $mailbox;
        $this->temp_dir = $temp_dir;
    }

    /**
     * @param array $answer See maraqa_identity_client::pull()
     */
    public function apply($answer)
    {
        // Two devices signing in at once would both add the second language: one of them is enough.
        $lock = $this->lock();

        if ($lock === false) {
            return;
        }

        try {
            $this->refresh();

            if ($answer['managed']) {
                $this->write($answer);
            }
            else {
                $this->stop();
            }
        }
        finally {
            if ($lock) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /**
     * Puts back what the identities had before the plugin, and forgets about them. For the command
     * line: the user is not signed in.
     *
     * @return bool False when there was nothing to put back
     */
    public function restore()
    {
        $state = $this->state();

        if (!$state['identities'] && !$state['original']) {
            return false;
        }

        $own      = $this->own_identities();
        $standard = $this->standard_id();

        foreach (array_intersect_key($state['original'], $own) as $id => $original) {
            $this->user->update_identity($id, array_intersect_key($original, array_flip(self::FIELDS)));

            if ($original['standard'] && ($standard === null || isset($state['identities'][$standard]))) {
                $this->user->set_default($id);
            }
        }

        foreach (array_intersect_key($state['identities'], $own) as $id => $identity) {
            if ($identity['created']) {
                $this->user->delete_identity($id);
            }
        }

        return $this->user->save_prefs([self::STATE => null], true);
    }

    /**
     * The identity if the platform manages it and locked it.
     *
     * @return array|null
     */
    public function locked($id)
    {
        $state = $this->state();

        if (!$state['managed'] || !$state['locked'] || !isset($state['identities'][$id])) {
            return null;
        }

        return $this->own_identities()[$id] ?? null;
    }

    /**
     * The platform no longer manages the mailbox: the last signature stays, and is the employee's
     * to change from now on.
     */
    private function stop()
    {
        $state = $this->state();

        if ($state['managed']) {
            $this->save(['managed' => false, 'locked' => false] + $state);
        }
    }

    /**
     * Writes the platform's identities.
     */
    private function write($answer)
    {
        $before = $this->state();
        $own    = $this->own_identities();
        $wanted = array_column($answer['identities'], null, 'locale');
        $first  = $answer['identities'][0]['locale'];
        $added  = false;

        // One that is gone, or that the employee gave another address, is not ours any more.
        $state = [
            'managed'    => true,
            'locked'     => $answer['locked'],
            'identities' => array_intersect_key($before['identities'], $own),
            'delivered'  => array_intersect_key($before['delivered'], $wanted),
        ] + $before;

        $places = $this->places($state['identities'], $wanted, $first);

        foreach ($wanted as $locale => $identity) {
            $print   = hash('sha256', json_encode([$identity['name'], $identity['organization'], $identity['hash']]));
            $changed = !isset($state['delivered'][$locale]) || $state['delivered'][$locale] !== $print;
            $id      = $places[$locale] ?? null;
            $record  = [
                'name'           => $identity['name'],
                'organization'   => $identity['organization'],
                'signature'      => $this->wash($identity['html']),
                'html_signature' => 1,
            ];

            // The employee removed it: it comes back only with something new, or when locked.
            if ($id === null && !$changed && !$answer['locked']) {
                continue;
            }

            // The first time, the identity the employee already has gets the default language.
            if ($id === null && $locale === $first && !$state['identities'] && $own) {
                $id = key($own);
            }

            if ($id === null) {
                $id = $this->user->insert_identity($record + ['email' => $this->mailbox, 'standard' => 0]);

                if (!$id) {
                    throw new RuntimeException("The identity in \"$locale\" could not be added");
                }

                $added = true;
            }
            else {
                $mine = isset($state['identities'][$id]) && $state['identities'][$id]['locale'] === $locale;

                if (($changed || !$mine || $answer['locked']) && !$this->holds($own[$id], $record)) {
                    $this->remember($own[$id], $state);

                    if (!$this->user->update_identity($id, $record)) {
                        throw new RuntimeException("The identity in \"$locale\" could not be saved");
                    }
                }
            }

            $places[$locale]             = $id;
            $state['delivered'][$locale] = $print;
            $state['identities'][$id]    = [
                'locale'  => $locale,
                'created' => !isset($own[$id]) || !empty($state['identities'][$id]['created']),
            ];

            // Saved at once: an identity we added and then forgot would be added again.
            if (!isset($own[$id])) {
                $this->save($state);
            }
        }

        // What we added for a language that is gone. The employee's own identity is never removed.
        $left = array_filter(array_diff_key($state['identities'], array_flip($places)), function ($identity) {
            return $identity['created'];
        });

        $this->make_default($places[$first] ?? null, $added || $state['default'] !== $first, $left, $state);

        foreach (array_keys($left) as $id) {
            $this->user->delete_identity($id);
        }

        $state['identities'] = array_diff_key($state['identities'], $left);
        $state['default']    = $first;

        if ($state !== $before) {
            $this->save($state);
        }
    }

    /**
     * Which of our identities carries which language.
     *
     * @return array locale => id
     */
    private function places($identities, $wanted, $first)
    {
        $places = [];

        foreach ($identities as $id => $identity) {
            if ($identity['created'] && isset($wanted[$identity['locale']])) {
                $places[$identity['locale']] = $id;
            }
        }

        // The employee's own identity goes before one we added: when its language was removed, it
        // takes the default one.
        foreach ($identities as $id => $identity) {
            if (!$identity['created']) {
                $places[isset($wanted[$identity['locale']]) ? $identity['locale'] : $first] = $id;
            }
        }

        return $places;
    }

    /**
     * Makes the default language's identity the default one: only when we added an identity, the
     * platform's default changed or the default one is leaving, and never in place of an identity
     * that is the employee's.
     */
    private function make_default($id, $reason, $left, $state)
    {
        $standard = $this->standard_id();

        if ($id === null || $standard == $id) {
            return;
        }

        if ($standard === null || (isset($state['identities'][$standard]) && ($reason || isset($left[$standard])))) {
            $this->user->set_default($id);
        }
    }

    /**
     * Keeps what an identity had before our first change to it, saved before that change is made.
     */
    private function remember($identity, &$state)
    {
        $id = $identity['identity_id'];

        if (isset($state['original'][$id]) || !empty($state['identities'][$id]['created'])) {
            return;
        }

        $state['original'][$id] = array_intersect_key($identity, array_flip(array_merge(self::FIELDS, ['standard'])));

        $this->save($state);
    }

    /**
     * Does the identity already say all this?
     */
    private function holds($identity, $record)
    {
        foreach ($record as $field => $value) {
            if ((string) $identity[$field] !== (string) $value) {
                return false;
            }
        }

        return true;
    }

    /**
     * The user's identities for the mailbox itself, the default one first.
     *
     * @return array id => identity
     */
    private function own_identities()
    {
        $own = [];

        foreach ($this->user->list_identities() as $identity) {
            if (mb_strtolower($identity['email']) === $this->mailbox) {
                $own[$identity['identity_id']] = $identity;
            }
        }

        return $own;
    }

    /**
     * The user's default identity, whatever its address is.
     */
    private function standard_id()
    {
        foreach ($this->user->list_identities() as $identity) {
            if ($identity['standard']) {
                return $identity['identity_id'];
            }
        }

        return null;
    }

    /**
     * What Roundcube does to a signature typed in its own form: scripts and the like are removed.
     */
    private function wash($html)
    {
        return rcmail_action_settings_index::wash_html($html);
    }

    private function state()
    {
        $prefs = $this->user->get_prefs();

        return (array) ($prefs[self::STATE] ?? []) + [
            'managed'    => false,
            'locked'     => false,
            'default'    => null,
            'identities' => [],
            'delivered'  => [],
            'original'   => [],
        ];
    }

    private function save($state)
    {
        if (!$this->user->save_prefs([self::STATE => $state])) {
            throw new RuntimeException('The preferences could not be saved');
        }
    }

    /**
     * Reads the preferences again: they were loaded before the platform answered, and another
     * request may have written since.
     */
    private function refresh()
    {
        $fresh = new rcube_user($this->user->ID);

        if ($fresh->ID) {
            $this->user->data['preferences'] = $fresh->data['preferences'];
            $this->user->prefs               = null;
        }
    }

    /**
     * @return resource|false|null False when another request holds the lock, null when there can be none
     */
    private function lock()
    {
        // Roundcube cleans up files with this prefix.
        $file = $this->temp_dir ? @fopen($this->temp_dir . '/RCMTEMPmaraqa' . (int) $this->user->ID, 'c') : false;

        if (!$file) {
            return null;
        }

        if (!flock($file, LOCK_EX | LOCK_NB)) {
            fclose($file);

            return false;
        }

        return $file;
    }
}
