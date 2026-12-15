<?php

/**
 * Puts back the names and signatures from before the plugin. Run on the server, as root or www-data:
 *
 *   php plugins/maraqa_identity_manager/bin/restore.php --user=name@example.com
 *   php plugins/maraqa_identity_manager/bin/restore.php --all
 *
 * A mailbox the plugin is still switched on for is skipped: it would get its signature again at the
 * next sign-in.
 */

// The folder may be reached from the web: nothing happens there.
if (php_sapi_name() !== 'cli') {
    http_response_code(404);
    exit;
}

define('INSTALL_PATH', dirname(__DIR__, 3) . '/');

if (!is_file(INSTALL_PATH . 'program/include/clisetup.php')) {
    fwrite(STDERR, 'Roundcube was not found in ' . INSTALL_PATH . "\n");
    exit(1);
}

require INSTALL_PATH . 'program/include/clisetup.php';
require_once __DIR__ . '/../maraqa_identity_manager.php';
require_once __DIR__ . '/../lib/maraqa_identity_sync.php';

$options = getopt('', ['user:', 'all']);
$wanted  = isset($options['user']) && is_string($options['user']) ? mb_strtolower(trim($options['user'])) : null;

if (isset($options['all']) === ($wanted !== null)) {
    fwrite(STDERR, "Usage: restore.php --user=name@example.com | --all\n");
    exit(1);
}

$rcube   = rcube::get_instance();
$enabled = in_array('maraqa_identity_manager', (array) $rcube->config->get('plugins', []));

if (is_file(__DIR__ . '/../config.inc.php')) {
    $rcube->config->load_from_file(realpath(__DIR__ . '/../config.inc.php'));
}

$db     = $rcube->get_dbh();
$result = $db->query('SELECT `user_id` FROM ' . $db->table_name('users', true) . ' ORDER BY `user_id`');
$ids    = [];

while ($row = $db->fetch_assoc($result)) {
    $ids[] = $row['user_id'];
}

$restored = $skipped = $failed = 0;

foreach ($ids as $id) {
    $user    = new rcube_user($id);
    $mailbox = maraqa_identity_manager::mailbox($user);
    $prefs   = $user->get_prefs();

    if ($mailbox === null || ($wanted !== null && $mailbox !== $wanted) || empty($prefs[maraqa_identity_sync::STATE])) {
        continue;
    }

    if ($enabled && maraqa_identity_manager::covers($rcube->config, $mailbox)) {
        echo "$mailbox: skipped, the plugin is still switched on for it\n";
        $skipped++;
        continue;
    }

    try {
        $done = (new maraqa_identity_sync($user, $mailbox))->restore();
    }
    catch (Throwable $e) {
        fwrite(STDERR, "$mailbox: " . $e->getMessage() . "\n");
        $done = false;
    }

    echo $mailbox . ($done ? ": restored\n" : ": not restored\n");
    $done ? $restored++ : $failed++;
}

echo "Restored: $restored, skipped: $skipped, failed: $failed\n";

exit($skipped || $failed || ($wanted !== null && !$restored) ? 1 : 0);
