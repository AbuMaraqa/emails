<?php

/*
 * As much of Roundcube 1.6.13 as the plugin uses, in memory. Each method does what the real one does
 * with the data the tests give it: compare with program/lib/Roundcube before changing one.
 */

define('RCUBE_CHARSET', 'UTF-8');

class rcube
{
    public static $instance;
    public static $errors = [];

    public $config;
    public $user;
    public $output;

    public static function get_instance()
    {
        return self::$instance;
    }

    public static function raise_error($arg, $log = false, $terminate = false)
    {
        self::$errors[] = $arg['message'] . ($terminate ? ' (terminated)' : '');
    }

    public static function Q($text)
    {
        return htmlspecialchars($text, ENT_QUOTES, RCUBE_CHARSET);
    }

    public function gettext($label)
    {
        return $label;
    }

    public function get_http_client($options = [])
    {
        return new GuzzleHttp\Client($options);
    }
}

class rcmail extends rcube
{
}

class rcube_config
{
    private $prop;

    public function __construct($prop = [])
    {
        $this->prop = $prop;
    }

    public function get($name, $default = null)
    {
        return $this->prop[$name] ?? $default;
    }

    public function set($name, $value)
    {
        $this->prop[$name] = $value;
    }
}

class rcube_output_stub
{
    public $ajax_call = false;
    public $framed    = false;

    public function get_env($name)
    {
        return $name === 'framed' ? $this->framed : null;
    }
}

class rcube_user
{
    /** The "database": users.preferences and the identities table. */
    public static $preferences = [];
    public static $identities  = [];
    public static $writes      = [];

    /** Writes the "database" refuses without a word, as the real one does: 'prefs', 'update', ... */
    public static $broken = [];

    public $ID;
    public $data;
    public $prefs;

    public function __construct($id)
    {
        $this->ID   = $id;
        $this->data = ['username' => 'name@example.com', 'preferences' => self::$preferences[$id] ?? null];

        if ($id && !isset(self::$preferences[$id])) {
            self::$preferences[$id] = null;
        }
    }

    public function get_username($part = null)
    {
        $name = $this->data['username'];

        return $part === 'mail' && strpos($name, '@') === false ? $name . '@' . $this->data['domain'] : $name;
    }

    public function get_prefs()
    {
        if (!isset($this->prefs)) {
            $this->prefs = $this->data['preferences'] ? unserialize($this->data['preferences']) : [];
        }

        return $this->prefs;
    }

    public function save_prefs($prefs, $no_session = false)
    {
        $this->prefs = array_filter($prefs + $this->get_prefs(), function ($value) {
            return $value !== null;
        });

        $this->data['preferences'] = serialize($this->prefs);

        // Roundcube says true whatever the database did (affected_rows() is never false).
        if (!in_array('prefs', self::$broken)) {
            self::$preferences[$this->ID] = $this->data['preferences'];
            self::$writes[]               = 'prefs';
        }

        return true;
    }

    public function list_identities()
    {
        $rows = array_filter(self::$identities, function ($row) {
            return $row['user_id'] === $this->ID;
        });

        usort($rows, function ($a, $b) {
            return [$b['standard'], $a['name'], $a['identity_id']] <=> [$a['standard'], $b['name'], $b['identity_id']];
        });

        return $rows;
    }

    public function get_identity($id)
    {
        return self::$identities[(int) $id] ?? null;
    }

    public function update_identity($id, $data)
    {
        if (in_array('update', self::$broken)) {
            return false;
        }

        self::$writes[] = "update $id";

        if ((self::$identities[$id]['user_id'] ?? null) !== $this->ID) {
            return false;
        }

        self::$identities[$id] = $data + self::$identities[$id];

        return true;
    }

    public function insert_identity($data)
    {
        $id = max(array_merge([0], array_keys(self::$identities))) + 1;

        self::$writes[]        = "insert $id";
        self::$identities[$id] = $data + ['identity_id' => $id, 'user_id' => $this->ID, 'organization' => '', 'bcc' => ''];

        return $id;
    }

    public function delete_identity($id)
    {
        if (in_array('delete', self::$broken)) {
            return false;
        }

        self::$writes[] = "delete $id";

        if (count($this->list_identities()) <= 1) {
            return false;
        }

        unset(self::$identities[$id]);

        return true;
    }

    public function set_default($id)
    {
        self::$writes[] = "default $id";

        foreach ($this->list_identities() as $row) {
            self::$identities[$row['identity_id']]['standard'] = (int) ($row['identity_id'] == $id);
        }
    }
}

abstract class rcube_plugin
{
    public $ID    = 'maraqa_identity_manager';
    public $hooks = [];

    abstract public function init();

    public function add_hook($name, $callback)
    {
        $this->hooks[$name] = $callback;
    }

    public function add_texts($dir)
    {
    }

    public function gettext($label)
    {
        return $label;
    }

    public function load_config()
    {
        if ($load = rcube::get_instance()->config->get('load_config_stub')) {
            $load();
        }
    }
}

class rcube_utils
{
    public static function idn_to_ascii($email)
    {
        return $email;
    }
}

class html
{
    public static function div($attributes, $content)
    {
        return "<div>$content</div>";
    }

    public static function p($attributes, $content)
    {
        return "<p>$content</p>";
    }
}

class rcmail_action_settings_index
{
    public static function wash_html($html)
    {
        return preg_replace('/<script.*?<\/script>/s', '', $html);
    }
}
