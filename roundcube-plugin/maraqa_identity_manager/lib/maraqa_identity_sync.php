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
 *   original    id => what the identity had before the plugin's first change, null when that is not known
 *   standard    Was the user's default identity one of ours the last time?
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
     * Puts back what the identities had before the plugin, then forgets about them. For the command
     * line: the user is not signed in. The state is the only copy of the old signatures, so it goes
     * last, and a failure before that leaves it for another try.
     *
     * @return array|null How many were put back, and how many have nothing to go back to. Null when
     *                    the plugin has no record of this user
     *
     * @throws RuntimeException When something could not be written
     */
    public function restore()
    {
        $state = $this->state();

        if (!$state['identities'] && !$state['original']) {
            return null;
        }

        $done = ['restored' => 0, 'unknown' => 0];

        foreach ($this->own_identities() as $id => $identity) {
            $original = $state['original'][$id] ?? null;

            if ($original !== null) {
                $record = array_intersect_key($original, array_flip(self::FIELDS));

                if (!$this->holds($identity, $record) && !$this->user->update_identity($id, $record)) {
                    throw new RuntimeException("Identity $id could not be put back");
                }

                if ($original['standard'] && $this->is_ours_or_none($this->standard_id(), $state)) {
                    $this->set_default($id);
                }

                $done['restored']++;
            }
            else if (isset($state['identities'][$id]) && !$state['identities'][$id]['created']) {
                $done['unknown']++;
            }
        }

        foreach (array_intersect_key($this->own_identities(), $state['identities']) as $id => $identity) {
            if (!$state['identities'][$id]['created']) {
                continue;
            }

            // Roundcube never deletes the last identity of a user: that one stays as it is.
            if (count($this->user->list_identities()) === 1) {
                $done['unknown']++;
            }
            else if (!$this->user->delete_identity($id)) {
                throw new RuntimeException("Identity $id could not be removed");
            }
        }

        $this->refresh();
        $this->user->save_prefs([self::STATE => null], true);

        if ($this->stored_state() !== null) {
            throw new RuntimeException('The signatures are back, but the preferences could not be saved');
        }

        return $done;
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
     * May nobody else write in the mailbox's name with a signature of their own?
     *
     * @return bool
     */
    public function is_locked()
    {
        $state = $this->state();

        return $state['managed'] && $state['locked'];
    }

    /**
     * The state as the database has it now, not as this request read it.
     *
     * @return array|null
     */
    public function stored_state()
    {
        $prefs = $this->stored_preferences();
        $prefs = $prefs ? unserialize($prefs) : null;

        return is_array($prefs) && isset($prefs[self::STATE]) ? $prefs[self::STATE] : null;
    }

    /**
     * Does one of our identities still carry its signature in HTML? What the employee changed in it
     * does not matter: Roundcube's editor rewrites the HTML on every save.
     *
     * @return bool
     */
    public function in_html()
    {
        $state = $this->state();

        if ($state['managed']) {
            return true;
        }

        foreach (array_intersect_key($this->own_identities(), $state['identities']) as $identity) {
            if ($identity['html_signature'] && trim((string) $identity['signature']) !== '') {
                return true;
            }
        }

        return false;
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
        $before  = $this->state();
        $own     = $this->own_identities();
        $first   = $answer['identities'][0]['locale'];
        $records = [];
        $prints  = [];
        $added   = false;

        foreach ($answer['identities'] as $identity) {
            $prints[$identity['locale']]  = hash('sha256', json_encode([$identity['name'], $identity['organization'], $identity['hash']]));
            $records[$identity['locale']] = [
                'name'           => $identity['name'],
                'organization'   => $identity['organization'],
                'signature'      => $this->wash($identity['html']),
                'html_signature' => 1,
            ];
        }

        // One that is gone, or that the employee gave another address, is not ours any more.
        $state = [
            'managed'    => true,
            'locked'     => $answer['locked'],
            'identities' => array_intersect_key($before['identities'], $own),
            'delivered'  => array_intersect_key($before['delivered'], $records),
        ] + $before;

        $places = $this->places($state['identities'], $records, $first);
        $base   = $this->adopt($own, $records, $places, $state);

        foreach ($records as $locale => $record) {
            $changed = !isset($state['delivered'][$locale]) || $state['delivered'][$locale] !== $prints[$locale];
            $id      = $places[$locale] ?? null;

            // The employee removed it: it comes back only with something new, or when locked.
            if ($id === null && !$changed && !$answer['locked']) {
                continue;
            }

            // The identity the employee already has gets the first language that has none.
            if ($id === null && $base !== null && !in_array($base, $places)) {
                $id = $base;
            }

            if ($id === null) {
                $places[$locale] = $this->add($locale, $record, $prints[$locale], $state);
                $added           = true;
                continue;
            }

            $mine = isset($state['identities'][$id]) && $state['identities'][$id]['locale'] === $locale;

            if (($changed || !$mine || $answer['locked']) && !$this->holds($own[$id], $record)) {
                $this->remember($own[$id], $state);

                if (!$this->user->update_identity($id, $record)) {
                    throw new RuntimeException("The identity in \"$locale\" could not be saved");
                }
            }

            $places[$locale]             = $id;
            $state['delivered'][$locale] = $prints[$locale];
            $state['identities'][$id]    = [
                'locale'  => $locale,
                'created' => !empty($state['identities'][$id]['created']),
            ];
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
        $state['standard']   = isset($state['identities'][$this->standard_id()]);

        if ($state !== $before) {
            $this->save($state);
        }
    }

    /**
     * Adds an identity and writes down that it is ours, or leaves nothing behind.
     *
     * @return int Its id
     */
    private function add($locale, $record, $print, &$state)
    {
        $id = $this->user->insert_identity($record + ['email' => $this->mailbox, 'standard' => 0]);

        if (!$id) {
            throw new RuntimeException("The identity in \"$locale\" could not be added");
        }

        $state['identities'][$id]    = ['locale' => $locale, 'created' => true];
        $state['delivered'][$locale] = $print;

        try {
            $this->save($state);
        }
        catch (Throwable $e) {
            // An identity we added and then forgot would be added again every time.
            $this->user->delete_identity($id);

            throw $e;
        }

        return $id;
    }

    /**
     * Takes up what is already there before anything is added. An identity that says exactly what we
     * would write is ours from a time whose record is lost. Roundcube writes all the preferences at
     * once, so another request, or a restored database, can take that record away.
     *
     * @return int|null The employee's own identity when none is known yet
     */
    private function adopt($own, $records, &$places, &$state)
    {
        $is_new  = !$state['identities'];
        $adopted = [];

        foreach (array_diff_key($records, $places) as $locale => $record) {
            foreach (array_diff_key($own, $state['identities'], array_flip($adopted)) as $id => $identity) {
                if ($this->holds($identity, $record)) {
                    $places[$locale] = $adopted[$locale] = $id;
                    break;
                }
            }
        }

        $base = $is_new && $own ? key($own) : null;

        if ($is_new && $adopted) {
            // The employee's own is older than any we added.
            $base  = min($adopted);
            $older = array_filter(array_keys($own), function ($id) use ($base) {
                return $id < $base;
            });

            if ($older && count($places) < count($records)) {
                $base = reset($older);
            }
        }

        foreach ($adopted as $locale => $id) {
            $state['identities'][$id] = ['locale' => $locale, 'created' => $id !== $base];

            if ($id === $base) {
                // What it had before us went with the record: a restore has to say so.
                $state['original'] += [$id => null];
            }
        }

        return $base;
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
     * Makes the default language's identity the default one: when we added an identity, the platform's
     * default changed or the default one is leaving, and never in place of an identity that is the
     * employee's. While locked it is put back whenever it was ours before.
     */
    private function make_default($id, $reason, $left, $state)
    {
        $standard = $this->standard_id();

        if ($id === null || $standard == $id) {
            return;
        }

        $is_free = $this->is_ours_or_none($standard, $state);
        $reason  = $reason || $standard === null || isset($left[$standard]);

        if (($is_free && $reason) || ($state['locked'] && ($is_free || $state['standard']))) {
            $this->set_default($id);
        }
    }

    private function is_ours_or_none($id, $state)
    {
        return $id === null || isset($state['identities'][$id]);
    }

    private function set_default($id)
    {
        $this->user->set_default($id);

        if ($this->standard_id() != $id) {
            throw new RuntimeException('The default identity could not be set');
        }
    }

    /**
     * Keeps what an identity had before our first change to it, saved before that change is made.
     */
    private function remember($identity, &$state)
    {
        $id = $identity['identity_id'];

        if (array_key_exists($id, $state['original']) || !empty($state['identities'][$id]['created'])) {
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
     * It leaves <link>, which would style the whole page or message around the signature.
     */
    private function wash($html)
    {
        $html = rcmail_action_settings_index::wash_html($html);

        return preg_replace(['~<style\b.*?</style\s*>~is', '~</?(?:style|link|meta|base)\b[^>]*>~i'], '', $html);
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
            'standard'   => false,
        ];
    }

    private function save($state)
    {
        $this->refresh();
        $this->user->save_prefs([self::STATE => $state]);

        // save_prefs() says yes also when the database said no.
        if ($this->stored_state() != $state) {
            throw new RuntimeException('The preferences could not be saved');
        }
    }

    /**
     * Reads the preferences again. They are written all at once, and were loaded before the platform
     * answered: what another request saved since must not be lost.
     */
    private function refresh()
    {
        $this->user->data['preferences'] = $this->stored_preferences();
        $this->user->prefs               = null;
    }

    private function stored_preferences()
    {
        $user = new rcube_user($this->user->ID);

        if (!$user->ID) {
            throw new RuntimeException('The user could not be read');
        }

        return $user->data['preferences'];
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
