<?php

declare(strict_types=1);

/*
 * The router script `wifi wardrive record` hands to PHP's built-in web server.
 * Not meant to be run by hand.
 */

use Sanchescom\WiFi\Shell\ShellCommandRunner;
use Sanchescom\WiFi\Wardrive\LivePage;

if (file_exists(__DIR__ . '/../../vendor/autoload.php')) {
    require __DIR__ . '/../../vendor/autoload.php';
} elseif (file_exists(__DIR__ . '/../../../autoload.php')) {
    require __DIR__ . '/../../../autoload.php';
} else {
    require __DIR__ . '/../vendor/autoload.php';
}

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$host = $_SERVER['HTTP_HOST'] ?? '';

(new LivePage((string) getenv('WIFI_WARDRIVE_FILE'), ShellCommandRunner::forCurrentOs()))->handle(
    is_string($host) ? $host : '',
    (string) parse_url(is_string($uri) ? $uri : '/', PHP_URL_PATH),
    trim((string) file_get_contents('/proc/sys/kernel/random/boot_id')),
    hrtime(true) / 1e9,
)->send();
