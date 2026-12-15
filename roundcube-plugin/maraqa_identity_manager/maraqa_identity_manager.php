<?php

/**
 * Maraqa identity manager
 *
 * Keeps the name, organization and signature of the signed-in mailbox as the Maraqa Mail platform
 * publishes them. The platform is asked after signing in and before composing, and whatever goes
 * wrong there is written to the log only: mail works as before with the signature it has.
 *
 * Hooks and methods checked against Roundcube 1.6.13.
 */
class maraqa_identity_manager extends rcube_plugin
{
    /** Where the plugin keeps its state: this key in the session and in the user's preferences. */
    const STATE = 'maraqa_identity_manager';

    /** Seconds before the platform is asked again after a failure, whatever the interval is. */
    const RETRY_AFTER = 600;

    /** @var rcmail */
    private $rcmail;

    /** @var bool|null Is there anything to do for this user? Null until it was looked up. */
    private $active;

    /**
     * Plugin initialization
     */
    public function init()
    {
        $this->rcmail = rcmail::get_instance();

        $this->add_hook('login_after', [$this, 'login_after']);
        $this->add_hook('ready', [$this, 'ready']);
        $this->add_hook('identity_form', [$this, 'identity_form']);
        $this->add_hook('identity_update', [$this, 'identity_update']);
        $this->add_hook('identity_delete', [$this, 'identity_delete']);
    }

    /**
     * Is the plugin set up, and for this mailbox? Also asked by bin/restore.php.
     *
     * @param rcube_config $config  Roundcube's configuration with the plugin's own loaded
     * @param string       $mailbox Address in lower case
     *
     * @return bool
     */
    public static function covers($config, $mailbox)
    {
        $url    = $config->get('maraqa_identity_manager_url');
        $secret = $config->get('maraqa_identity_manager_secret');

        if (!is_string($url) || trim($url) === '' || !is_string($secret) || trim($secret) === '') {
            return false;
        }

        $only = array_filter(array_map('trim', (array) $config->get('maraqa_identity_manager_only', [])));

        return empty($only) || in_array($mailbox, array_map('mb_strtolower', $only), true);
    }

    /**
     * The mailbox of a Roundcube user as a full address in lower case. A name without a domain gets
     * the one Roundcube gives it (the mail_domain option, then the mail host).
     *
     * @param rcube_user $user
     *
     * @return string|null Null when there is no real address
     */
    public static function mailbox($user)
    {
        $mailbox = mb_strtolower(trim((string) $user->get_username('mail')));

        return preg_match('/^[^@\s]+@[^@\s]+\.[^@\s.]+$/uD', $mailbox) && strlen($mailbox) <= 255 ? $mailbox : null;
    }

    /**
     * After signing in through Roundcube's own form.
     */
    public function login_after($args)
    {
        $this->guard(function () {
            if ($this->is_active()) {
                $this->sync();
            }
        });

        return $args;
    }

    /**
     * Before every action of a signed-in user.
     */
    public function ready($args)
    {
        // Each on its own: a platform that does not answer changes nothing in how mail is written.
        $this->guard(function () use ($args) {
            if ($this->is_active() && $this->is_due($args['action'] === 'compose')) {
                $this->sync();
            }
        });

        $this->guard(function () {
            if ($this->is_active()) {
                $this->compose_in_html();
            }
        });

        return $args;
    }

    /**
     * The identity form: what the platform manages is shown, not edited.
     */
    public function identity_form($args)
    {
        $this->guard(function () use (&$args) {
            $identity = $this->locked_identity($args['record']['identity_id'] ?? 0);

            if ($identity === null) {
                return;
            }

            $this->add_texts('localization/');

            $form = $args['form'];

            foreach (['name', 'organization'] as $field) {
                if (isset($form['addressing']['content'][$field])) {
                    $form['addressing']['content'][$field]['disabled'] = true;
                }
            }

            if (isset($form['signature'])) {
                // No editor: the signature as it is, in a frame that runs nothing.
                $form['signature']['content'] = $this->preview($identity);
            }

            // Elastic has no right-to-left layout: the text finds its own direction.
            $text = html::p(['style' => 'margin:0;unicode-bidi:plaintext'], rcube::Q($this->gettext('lockednote')));
            $note = html::div(['class' => 'boxinformation', 'role' => 'note'], $text);

            $args['form'] = ['maraqa' => ['name' => $this->gettext('managed'), 'content' => $note]] + $form;
        });

        return $args;
    }

    /**
     * Saving an identity: the form is not trusted, what is locked keeps its stored value.
     */
    public function identity_update($args)
    {
        $this->guard(function () use (&$args) {
            $identity = $this->locked_identity($args['id']);

            if ($identity === null) {
                return;
            }

            foreach (maraqa_identity_sync::FIELDS as $field) {
                $args['record'][$field] = $identity[$field];
            }
        });

        return $args;
    }

    /**
     * Deleting identities (the browser may send several ids): not a locked one.
     */
    public function identity_delete($args)
    {
        $this->guard(function () use (&$args) {
            foreach (explode(',', (string) $args['id']) as $id) {
                if ($this->locked_identity($id) !== null) {
                    $this->add_texts('localization/');

                    $args['abort']   = true;
                    $args['result']  = false;
                    $args['message'] = $this->gettext('lockeddelete');
                }
            }
        });

        return $args;
    }

    /**
     * Runs a part of the plugin so that nothing it does can stop Roundcube.
     */
    private function guard($callback)
    {
        $level = ob_get_level();

        try {
            $callback();
        }
        catch (Throwable $e) {
            // A configuration file with a mistake in it leaves Roundcube's output buffer open.
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            $this->log($e);
        }
    }

    /**
     * Writes a failure to Roundcube's error log, without the secret.
     */
    private function log($e)
    {
        $message = get_class($e) . ': ' . $e->getMessage();
        $secret  = $this->rcmail->config->get('maraqa_identity_manager_secret');

        if (is_string($secret) && trim($secret) !== '') {
            $message = str_replace(trim($secret), '***', $message);
        }

        rcube::raise_error([
                'code'    => 500,
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
                'message' => $this->ID . ': ' . $message,
            ], true, false
        );
    }

    /**
     * Is there a signed-in mailbox the plugin is switched on for?
     */
    private function is_active()
    {
        if ($this->active === null) {
            $this->active = false;

            $this->load_config();

            $user    = $this->rcmail->user;
            $mailbox = $user && $user->ID ? self::mailbox($user) : null;

            $this->active = $mailbox !== null && self::covers($this->rcmail->config, $mailbox);
        }

        return $this->active;
    }

    /**
     * Is it time to ask the platform? Once in a session on its first page (a sign-in that did not go
     * through Roundcube's form, like FastPanel's, is seen here), then only before composing.
     */
    private function is_due($composing)
    {
        $output = $this->rcmail->output;

        if (!empty($output->ajax_call) || (!$composing && $output->get_env('framed'))) {
            return false;
        }

        $last = $_SESSION[self::STATE] ?? null;

        if (!is_array($last)) {
            return true;
        }

        $interval = max(60, (int) $this->rcmail->config->get('maraqa_identity_manager_interval', 600));

        if (!empty($last['failed'])) {
            $interval = max($interval, self::RETRY_AFTER);
        }

        return $composing && time() - $last['time'] >= $interval;
    }

    /**
     * Asks the platform and puts its answer in the user's identities.
     */
    private function sync()
    {
        require_once __DIR__ . '/lib/maraqa_identity_client.php';

        // Failed until it is done: whatever happens below, nobody waits for it again soon.
        $_SESSION[self::STATE] = ['time' => time(), 'failed' => true];

        $config = $this->rcmail->config;
        $client = new maraqa_identity_client(
            trim($config->get('maraqa_identity_manager_url')),
            trim($config->get('maraqa_identity_manager_secret'))
        );

        $answer = $client->pull(self::mailbox($this->rcmail->user));

        $this->identities()->apply($answer);

        $_SESSION[self::STATE] = ['time' => time(), 'failed' => false];
    }

    /**
     * An HTML signature shows its layout only in an HTML message. Roundcube writes plain text unless
     * told otherwise, so for a managed user who never chose, HTML becomes the default. Nothing is
     * saved, and "never" chosen in the settings is saved by Roundcube and wins from then on.
     */
    private function compose_in_html()
    {
        $config = $this->rcmail->config;

        if (!$config->get('maraqa_identity_manager_html_compose', true)
            || in_array('htmleditor', (array) $config->get('dont_override'))
            || in_array((int) $config->get('htmleditor'), [1, 4])
        ) {
            return;
        }

        $prefs = $this->rcmail->user->get_prefs();

        if (!isset($prefs['htmleditor']) && !empty($prefs[self::STATE]['managed'])) {
            $config->set('htmleditor', 1);
        }
    }

    /**
     * The stored identity if the platform manages it and locked it.
     *
     * @return array|null
     */
    private function locked_identity($id)
    {
        return $this->is_active() ? $this->identities()->locked((int) $id) : null;
    }

    /**
     * The signature in a frame without scripts, forms or access to the page.
     */
    private function preview($identity)
    {
        $html = '<!DOCTYPE html><html><head><meta charset="' . RCUBE_CHARSET . '"></head>'
            . '<body style="margin:12px;background:#fff;color:#000">' . $identity['signature'] . '</body></html>';

        return '<iframe id="maraqa-signature" sandbox="" title="' . rcube::Q($this->rcmail->gettext('signature')) . '"'
            . ' style="width:100%;height:360px;border:1px solid #ced4da;border-radius:4px;background:#fff"'
            . ' srcdoc="' . htmlspecialchars($html, ENT_QUOTES, RCUBE_CHARSET) . '"></iframe>';
    }

    /**
     * @return maraqa_identity_sync
     */
    private function identities()
    {
        require_once __DIR__ . '/lib/maraqa_identity_sync.php';

        $user = $this->rcmail->user;

        return new maraqa_identity_sync($user, self::mailbox($user), $this->rcmail->config->get('temp_dir'));
    }
}
