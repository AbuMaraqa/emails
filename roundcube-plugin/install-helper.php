<?php

/**
 * The parts of install.sh that PHP does better. Run by install.sh only, with the PHP that serves
 * Roundcube, and as its user wherever Roundcube's or the plugin's own files are loaded. The secret
 * comes in through standard input, never as an argument: those can be seen by everyone on the server.
 *
 *   block on|off                    Roundcube's configuration in, the same with or without our block out
 *   settings <mode> [mailbox]       the secret in, the plugin's new configuration out (old one in $argv[4])
 *   secret <file>                   the secret of a plugin's configuration file
 *   check <url> <mailbox>           the secret in, what the platform answers out
 *   database <roundcube>            options for mysqldump
 *   state <roundcube> <mailbox>     does Roundcube load the plugin, and for this mailbox?
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(404);
    exit;
}

const PLUGIN    = 'maraqa_identity_manager';
const BEGIN     = '// >>> maraqa_identity_manager (install.sh writes these lines, install.sh off removes them)';
const END       = '// <<< maraqa_identity_manager';
const MISTAKE   = 3;
const ELSEWHERE = 5;

/**
 * Loads a plugin configuration file. PHP's own message about a mistake may hold the secret: never shown.
 */
function load_settings($file)
{
    set_error_handler(function () {
        throw new ErrorException();
    });

    try {
        $config = [];

        if (is_file($file)) {
            ob_start();
            include $file;
            ob_end_clean();
        }
    }
    catch (Throwable $e) {
        exit(MISTAKE);
    }

    restore_error_handler();

    return $config;
}

/**
 * Starts Roundcube as its own scripts in bin/ do.
 */
function start_roundcube($folder)
{
    define('INSTALL_PATH', rtrim($folder, '/') . '/');
    require INSTALL_PATH . 'program/include/clisetup.php';

    return rcube::get_instance();
}

$command = $argv[1] ?? '';

if ($command === 'block') {
    $text = stream_get_contents(STDIN);
    $text = preg_replace('~\n' . preg_quote(BEGIN, '~') . '\n.*?\n' . preg_quote(END, '~') . '\n~s', '', $text);

    // Someone switched it on by hand: our block alone would not decide any more.
    if (strpos($text, PLUGIN) !== false) {
        exit(ELSEWHERE);
    }

    if ($argv[2] === 'on') {
        // The semicolon ends a last statement that only a closing tag ended.
        $block = "\n" . BEGIN . "\n;\$config['plugins'][] = '" . PLUGIN . "';\n" . END . "\n";
        $end   = preg_match('~\?>\s*\z~', $text, $match, PREG_OFFSET_CAPTURE) ? $match[0][1] : strlen($text);
        $text  = substr($text, 0, $end) . $block . substr($text, $end);
    }

    echo $text;
}
else if ($command === 'secret') {
    echo load_settings($argv[2])[PLUGIN . '_secret'] ?? '';
}
else if ($command === 'settings') {
    $mode    = $argv[2];
    $mailbox = $argv[3];
    $config  = load_settings($argv[4]);
    $only    = array_values(array_filter((array) ($config[PLUGIN . '_only'] ?? []), 'is_string'));

    if ($mode === 'trial') {
        $only = [$mailbox];
    }
    else if ($mode === 'all') {
        $only = ['*'];
    }
    else if ($mode === 'add' && !in_array('*', $only, true)) {
        $only = array_values(array_unique(array_merge($only, [$mailbox])));
    }
    else if ($mode === 'remove') {
        $only = array_values(array_diff($only, [$mailbox]));
    }

    $config = [
        PLUGIN . '_url'    => $argv[5],
        PLUGIN . '_secret' => trim(stream_get_contents(STDIN)),
        PLUGIN . '_only'   => $only,
    ] + $config;

    echo "<?php\n\n// Written by install.sh. What each line means: config.inc.php.dist\n\n";

    foreach ($config as $name => $value) {
        $value = is_array($value) ? '[' . implode(', ', array_map(function ($item) {
            return var_export($item, true);
        }, $value)) . ']' : var_export($value, true);

        echo "\$config['$name'] = $value;\n";
    }
}
else if ($command === 'check') {
    require __DIR__ . '/' . PLUGIN . '/lib/maraqa_identity_client.php';

    if (!function_exists('curl_init')) {
        exit("no-curl\n");
    }

    try {
        $answer = (new maraqa_identity_client($argv[2], trim(stream_get_contents(STDIN))))->pull($argv[3]);

        echo $answer['managed'] ? "managed\n" : "unmanaged\n";
    }
    catch (Throwable $e) {
        echo $e->getCode() ? $e->getCode() . "\n" : 'error ' . $e->getMessage() . "\n";
    }
}
else if ($command === 'database') {
    $rcube  = start_roundcube($argv[2]);
    $dsn    = rcube_db::parse_dsn($rcube->config->get('db_dsnw'));
    $prefix = $rcube->config->get('db_prefix');
    $quote  = function ($value) {
        return '"' . addcslashes((string) $value, "\\\"") . '"';
    };

    echo "# type={$dsn['phptype']}\n# database={$dsn['database']}\n# tables={$prefix}users {$prefix}identities\n[client]\n";

    foreach (['user' => 'username', 'password' => 'password', 'host' => 'hostspec', 'port' => 'port', 'socket' => 'socket'] as $option => $part) {
        if (!empty($dsn[$part])) {
            echo "$option={$quote($dsn[$part])}\n";
        }
    }
}
else if ($command === 'state') {
    $rcube = start_roundcube($argv[2]);
    $logs  = rtrim((string) $rcube->config->get('log_dir', INSTALL_PATH . 'logs'), '/');

    if (!in_array(PLUGIN, (array) $rcube->config->get('plugins', [])) || !class_exists(PLUGIN, false)) {
        exit("off\n\n$logs/errors.log\n");
    }

    $config = load_settings(INSTALL_PATH . 'plugins/' . PLUGIN . '/config.inc.php');
    $rcube->config->merge($config);

    echo $argv[3] !== '' && maraqa_identity_manager::covers($rcube->config, $argv[3]) ? "covers\n" : "on\n";
    echo implode(' ', (array) ($config[PLUGIN . '_only'] ?? [])), "\n$logs/errors.log\n";
}
else {
    exit(1);
}
