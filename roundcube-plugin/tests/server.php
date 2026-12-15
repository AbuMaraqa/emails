<?php

// A platform for the tests (php -S): the path says how it behaves.

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($path === '/slow') {
    sleep(6);
}

if ($path === '/redirect') {
    header('Location: /unmanaged', true, 307);
    exit;
}

if ($path === '/large') {
    exit(str_repeat('x', 2 * 1048576));
}

if (preg_match('~^/status/(\d+)$~', $path, $match)) {
    http_response_code((int) $match[1]);
}

header('Content-Type: application/json');

echo $path === '/garbage' ? '<html>Bad gateway' : '{"managed": false}';
