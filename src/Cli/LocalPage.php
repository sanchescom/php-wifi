<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Cli;

use Sanchescom\WiFi\Exception\InvalidArgument;
use Sanchescom\WiFi\Shell\Os;

/** A page of `wifi heatmap` or `wifi scanner`: PHP's own web server on this computer, and a browser on it. */
final class LocalPage
{
    /**
     * Only this computer's own browser, under this name: a web page elsewhere that points a domain of
     * its own at 127.0.0.1 could otherwise read what the page reads.
     */
    public static function isLocal(string $host): bool
    {
        return preg_match('/^(127\.0\.0\.1|localhost)(:\d+)?$/D', $host) === 1;
    }

    /** Serves `bin/wifi-<name>.php` until Ctrl-C, which the terminal sends to the web server as well. */
    public static function serve(string $name, int $port, bool $openBrowser): void
    {
        $address = '127.0.0.1:' . $port;
        $null = Os::current() === Os::Windows ? 'NUL' : '/dev/null';
        $server = proc_open(
            [PHP_BINARY, '-S', $address, dirname(__DIR__, 2) . '/bin/wifi-' . $name . '.php'],
            [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );

        if ($server === false) {
            throw new InvalidArgument($name . ': could not start the web server.');
        }

        // Ctrl-C reaches the web server by itself; a stop sent to this process alone has to be passed on.
        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, static fn () => proc_terminate($server));
        }

        // One line says that it listens, perhaps after warnings about php.ini. If none does, the server has
        // exited, and its last line says why.
        $last = '';

        while (!str_contains($last, ') started')) {
            $line = fgets($pipes[2]);

            if ($line === false) {
                proc_close($server);

                throw new InvalidArgument($name . ': ' . trim($last));
            }

            $last = $line;
        }

        echo sprintf('%s: http://%s/ (Ctrl-C to stop)', ucfirst($name), $address) . PHP_EOL;

        if ($openBrowser) {
            // Best effort: without a desktop the address above is all there is. In the background, since
            // xdg-open may stay until the browser is closed.
            exec(sprintf(match (Os::current()) {
                Os::Darwin => 'open http://%s/ > /dev/null 2>&1 &',
                Os::Linux => 'xdg-open http://%s/ > /dev/null 2>&1 &',
                Os::Windows => 'start "" http://%s/',
            }, $address));
        }

        // Reads the request log away, so the server never blocks on a full pipe. In short waits: a signal
        // is only handled between them. Windows has no such signals, and cannot select on these pipes.
        while (!feof($pipes[2])) {
            $read = [$pipes[2]];
            $write = $except = null;

            if (Os::current() === Os::Windows || @stream_select($read, $write, $except, 1) > 0) {
                fgets($pipes[2]);
            }
        }

        proc_close($server);
    }
}
