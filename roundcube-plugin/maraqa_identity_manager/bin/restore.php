<?php

/**
 * Puts back the names and signatures from before the plugin. install.sh restore runs it; by hand, as
 * the web server's user and with its PHP:
 *
 *   php plugins/maraqa_identity_manager/bin/restore.php --user=name@example.com
 *   php plugins/maraqa_identity_manager/bin/restore.php --all
 *
 * Ends with 0 only when every mailbox asked for has its old signature again.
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
$config  = __DIR__ . '/../config.inc.php';

try {
    // PHP's own message about a mistake in the file may hold the secret.
    if (is_file($config) && !$rcube->config->load_from_file(realpath($config))) {
        throw new RuntimeException();
    }
}
catch (Throwable $e) {
    fwrite(STDERR, "تعذّرت قراءة إعداد الإضافة config.inc.php\n");
    exit(1);
}

$db     = $rcube->get_dbh();
$result = $db->query('SELECT `user_id` FROM ' . $db->table_name('users', true) . ' ORDER BY `user_id`');
$ids    = [];

while ($row = $db->fetch_assoc($result)) {
    $ids[] = $row['user_id'];
}

$restored = $problems = 0;

foreach ($ids as $id) {
    $user    = new rcube_user($id);
    $mailbox = maraqa_identity_manager::mailbox($user);

    if ($mailbox === null || ($wanted !== null && $mailbox !== $wanted)) {
        continue;
    }

    $sync = new maraqa_identity_sync($user, $mailbox);

    if ($sync->stored_state() === null) {
        if ($wanted !== null) {
            echo "$mailbox: لا توجد نسخة محفوظة. إما أن الإضافة لم تغيّر شيئًا في هذا البريد، وإما أن سجلّها ضاع.\n";
            $problems++;
        }

        continue;
    }

    if ($enabled && maraqa_identity_manager::covers($rcube->config, $mailbox)) {
        echo "$mailbox: لم يُستعَد، لأن الإضافة ما زالت تعمل له.\n";
        $problems++;
        continue;
    }

    try {
        $done = $sync->restore();
    }
    catch (Throwable $e) {
        fwrite(STDERR, "$mailbox: لم يُستعَد، والنسخة المحفوظة باقية. السبب: " . $e->getMessage() . "\n");
        $problems++;
        continue;
    }

    if ($done['restored'] > 0) {
        echo "$mailbox: عاد الاسم والتوقيع القديمان.\n";
        $restored++;
    }

    if ($done['unknown'] > 0) {
        echo "$mailbox: بقي توقيع المنصة في هوية واحدة على الأقل، لأن الأصل غير محفوظ. غيّره من إعدادات البريد.\n";
        $problems++;
    }
}

if ($wanted !== null && !$restored && !$problems) {
    echo "$wanted: لم يدخل أحد بهذا البريد إلى Roundcube بعد.\n";
    $problems++;
}

echo "استُعيد: {$restored}، ولم يُستعَد أو ينقصه شيء: {$problems}\n";

exit($problems ? 1 : 0);
