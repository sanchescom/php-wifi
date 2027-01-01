<?php

declare(strict_types=1);

/*
 * The router script `wifi scanner` hands to PHP's built-in web server.
 * Not meant to be run by hand.
 */

use Sanchescom\WiFi\Cli\WiFiCli;
use Sanchescom\WiFi\Scanner\ScannerPage;

if (file_exists(__DIR__ . '/../../vendor/autoload.php')) {
    require __DIR__ . '/../../vendor/autoload.php';
} elseif (file_exists(__DIR__ . '/../../../autoload.php')) {
    require __DIR__ . '/../../../autoload.php';
} else {
    require __DIR__ . '/../vendor/autoload.php';
}

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$host = $_SERVER['HTTP_HOST'] ?? '';

(new ScannerPage(WiFiCli::buildWifi()[0]))->handle(
    is_string($host) ? $host : '',
    (string) parse_url(is_string($uri) ? $uri : '/', PHP_URL_PATH),
    $_GET['heard'] ?? null,
)->send();
