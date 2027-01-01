<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Cli;

use Sanchescom\WiFi\Exception\InvalidArgument;
use Sanchescom\WiFi\Exception\UnsupportedOperation;
use Sanchescom\WiFi\Shell\CommandRunner;
use Sanchescom\WiFi\Shell\Os;
use Sanchescom\WiFi\Wardrive\MapPage;
use Sanchescom\WiFi\Wardrive\Place;
use Sanchescom\WiFi\Wardrive\Recorder;
use Sanchescom\WiFi\Wardrive\Recording;
use Sanchescom\WiFi\Wardrive\Streets;
use Sanchescom\WiFi\Wardrive\Survey;
use Sanchescom\WiFi\Wardrive\Track;
use Sanchescom\WiFi\Wardrive\WigleCsv;
use Sanchescom\WiFi\Wardrive\WigleUpload;
use RuntimeException;
use splitbrain\phpcli\Options;

/** `wifi wardrive record` in the car, `map` at home, `upload` to share it. */
final class WardriveCommand
{
    /** One scan in this many seconds leaves the radio time for the phone it is joined to. */
    private const PERIOD_SECONDS = 2.0;
    private const REPORT_EVERY = 30;
    /** Options without a value; the others take the next word, see {@see self::optionsFirst()}. */
    private const FLAGS = ['--streets', '--help', '--no-colors', '-h'];

    public static function register(Options $options): void
    {
        $options->registerCommand('wardrive', 'Record networks from a moving car, then put them on a map');
        $options->registerArgument('action', 'record, map or upload', true, 'wardrive');
        $options->registerArgument(
            'recording',
            'The recording (record: default scans.jsonl); upload: the CSV file of --wigle',
            false,
            'wardrive',
        );
        $options->registerArgument('route', 'map: the GPX file of a tracker app', false, 'wardrive');

        foreach (
            [
                'device' => 'record: which device to use (auto-detected when omitted)',
                'port' => 'record: port of the page for the phone (default: 8080)',
                'output' => 'map: the file to write (default: wardrive.html)',
                'wigle' => 'map: also write a CSV file for wigle.net; nothing is uploaded',
                'token-file' => 'upload: file with <API Name>:<API Token> of wigle.net/account ("-": stdin)',
                'hide-home' => 'map: leave out this many metres around both ends of the route, and what moves',
                'shift' => 'map: seconds to add to the recording\'s time (default: worked out)',
            ] as $name => $help
        ) {
            $options->registerOption($name, $help, null, true, 'wardrive');
        }

        $options->registerOption(
            'streets',
            'map: draw the streets; downloads them from OpenStreetMap, which then knows the area',
            null,
            false,
            'wardrive',
        );
    }

    /**
     * The options parser stops at the first plain word, so `wardrive map a b --streets` would lose the option.
     *
     * @param list<string> $words what follows "wardrive"
     * @return list<string>
     */
    public static function optionsFirst(array $words): array
    {
        $options = [];
        $plain = [];

        while ($words !== []) {
            $word = array_shift($words);

            if (!str_starts_with($word, '-')) {
                $plain[] = $word;

                continue;
            }

            $options[] = $word;

            if (!str_contains($word, '=') && !in_array($word, self::FLAGS, true) && $words !== []) {
                $options[] = array_shift($words);
            }
        }

        return [...$options, ...$plain];
    }

    /** @param list<string> $arguments */
    public function map(
        array $arguments,
        string $output,
        ?string $wigle,
        ?string $hideHome,
        ?string $shift,
        bool $streets,
    ): void {
        if (count($arguments) !== 2) {
            throw new InvalidArgument('wardrive map: give the recording and the GPX file.');
        }

        if ($hideHome !== null && (!ctype_digit($hideHome) || (int) $hideHome < 1)) {
            throw new InvalidArgument('wardrive map: --hide-home must be a number of metres.');
        }

        if ($shift !== null && !is_numeric($shift)) {
            throw new InvalidArgument('wardrive map: --shift must be a number of seconds.');
        }

        $gpx = @file_get_contents($arguments[1]);

        if ($gpx === false) {
            throw new InvalidArgument(sprintf('Cannot read "%s".', $arguments[1]));
        }

        $track = Track::fromGpx($gpx);
        $survey = Survey::of(
            Recording::read($arguments[0]),
            $track,
            $shift === null ? null : (float) $shift,
            (int) $hideHome,
        );
        $drawn = [];

        if ($streets) {
            try {
                $drawn = Streets::around($survey->places);
            } catch (RuntimeException $exception) {
                fwrite(STDERR, $exception->getMessage() . ' The map has no streets.' . PHP_EOL);
            }
        }

        self::write($output, MapPage::of($survey, $drawn));

        if ($wigle !== null) {
            self::write($wigle, WigleCsv::of($survey));
        }

        self::report($survey, $track);
        echo sprintf('Map: %s', $output) . PHP_EOL;

        if ($wigle !== null) {
            echo sprintf('For wigle.net: %s', $wigle) . PHP_EOL;
        }

        if ($hideHome === null) {
            echo 'The route may lead to your home: use --hide-home 500 for anything you share.' . PHP_EOL;
        }
    }

    /** @param list<string> $arguments */
    public function upload(array $arguments, bool $wantsChanges, string|false $credentials): void
    {
        // Ignored in silence, it would publish the home somebody asked to leave out.
        if ($wantsChanges) {
            throw new InvalidArgument(
                'wardrive upload sends the file as it is. Give --hide-home and --shift to wardrive map, with --wigle.',
            );
        }

        if (count($arguments) !== 1) {
            throw new InvalidArgument('wardrive upload: give the CSV file that map wrote with --wigle.');
        }

        if ($credentials === false) {
            throw new InvalidArgument(
                'wardrive upload: --token-file is missing. It holds <API Name>:<API Token> from wigle.net/account.',
            );
        }

        $csv = @file_get_contents($arguments[0]);

        if ($csv === false) {
            throw new InvalidArgument(sprintf('Cannot read "%s".', $arguments[0]));
        }

        $id = WigleUpload::send($csv, trim($credentials));

        echo sprintf('Uploaded to wigle.net: %s. See https://wigle.net/uploads', $id) . PHP_EOL;
    }

    public function record(CommandRunner $runner, string $device, string $file, int $port): void
    {
        if (Os::current() !== Os::Linux) {
            throw UnsupportedOperation::platform(PHP_OS_FAMILY);
        }

        if ($port < 1 || $port > 65535) {
            throw new InvalidArgument('wardrive record: --port must be 1–65535.');
        }

        $boot = trim((string) file_get_contents('/proc/sys/kernel/random/boot_id'));
        $recorder = new Recorder($runner, $device, $boot);
        $first = $recorder->scan(); // Before the file and the page: without root this is where it ends.
        $recording = new Recording($file);
        $recording->add($first);
        $server = self::serve($file, $port);
        $stopped = false;

        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, static function () use (&$stopped): void {
                $stopped = true;
            });
            pcntl_signal(SIGINT, static function () use (&$stopped): void {
                $stopped = true;
            });
        }

        echo sprintf('Recording to %s (Ctrl-C to stop)', $file) . PHP_EOL;
        echo sprintf('Page: http://<address of this device>:%d/', $port) . PHP_EOL;

        $heard = [];
        $failed = 0;
        $scan = $first;

        try {
            for ($count = 1; !self::isTrue($stopped); $count++) {
                $failed += $scan->ok ? 0 : 1;

                foreach ($scan->sightings as $sighting) {
                    $heard[$sighting->bssid] = true;
                }

                if ($count % self::REPORT_EVERY === 0) {
                    fwrite(STDERR, sprintf(
                        '%s %d access points, %d scans, %d failed',
                        date('H:i:s'),
                        count($heard),
                        $count,
                        $failed,
                    ) . PHP_EOL);
                }

                $started = hrtime(true) / 1e9;
                $scan = $recorder->scan();
                $recording->add($scan);

                if (!proc_get_status($server)['running']) {
                    $server = self::serve($file, $port);
                }

                usleep((int) max(0, (self::PERIOD_SECONDS - (hrtime(true) / 1e9 - $started)) * 1e6));
            }
        } finally {
            proc_terminate($server);
            proc_close($server);
        }
    }

    /** The signal handlers change it behind the analyser's back. */
    private static function isTrue(bool $value): bool
    {
        return $value;
    }

    /** @return resource */
    private static function serve(string $file, int $port)
    {
        $null = ['file', '/dev/null', 'w'];
        $server = proc_open(
            // On every address: which one the phone's hotspot gives this device is not known yet. The page
            // only shows what anyone nearby can receive, and takes no input.
            [PHP_BINARY, '-S', '0.0.0.0:' . $port, dirname(__DIR__, 2) . '/bin/wifi-wardrive.php'],
            [0 => ['file', '/dev/null', 'r'], 1 => $null, 2 => $null],
            $pipes,
            null,
            ['WIFI_WARDRIVE_FILE' => (string) realpath($file)] + getenv(),
        );

        usleep(300000);

        if ($server === false || !proc_get_status($server)['running']) {
            throw new InvalidArgument(sprintf('wardrive record: no page on port %d; is the port taken?', $port));
        }

        return $server;
    }

    private static function report(Survey $survey, Track $track): void
    {
        $moving = count(array_filter($survey->places, static fn (Place $place): bool => $place->moving));

        echo sprintf('%d access points on the map, %d of them moving.', count($survey->places), $moving) . PHP_EOL;

        if ($survey->unplaced > 0) {
            echo sprintf('%d more were heard where the route has no points', $survey->unplaced);
            $pauses = array_map(
                static fn (array $pause): string => gmdate('H:i', (int) $pause['from']) . '–'
                    . gmdate('H:i', (int) $pause['to']),
                array_filter($track->pauses(), static fn (array $pause): bool => $pause['to'] - $pause['from'] > 60),
            );
            echo ($pauses === [] ? '' : ' (' . implode(', ', $pauses) . ' UTC)') . '.' . PHP_EOL;
        }

        if ($survey->passOffset !== null) {
            echo sprintf('Roads driven twice agree to within %.0f m', $survey->passOffset)
                . ($survey->shiftIsFitted ? sprintf(' (time shifted by %+.1f s)', $survey->shift) : '')
                . '.' . PHP_EOL;
        }
    }

    private static function write(string $file, string $contents): void
    {
        if (@file_put_contents($file, $contents) !== strlen($contents)) {
            throw new InvalidArgument(sprintf('Cannot write to "%s".', $file));
        }
    }
}
