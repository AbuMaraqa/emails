<?php

// The platform's vendor folder gives PHPUnit and Guzzle (Roundcube ships Guzzle too). Nothing of
// the platform itself is loaded.
require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/stubs.php';
require __DIR__ . '/../maraqa_identity_manager/maraqa_identity_manager.php';
require __DIR__ . '/../maraqa_identity_manager/lib/maraqa_identity_client.php';
require __DIR__ . '/../maraqa_identity_manager/lib/maraqa_identity_sync.php';
