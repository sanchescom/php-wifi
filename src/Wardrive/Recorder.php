<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Wardrive;

use Sanchescom\WiFi\Backend\Linux\ToolPath;
use Sanchescom\WiFi\Exception\PermissionDenied;
use Sanchescom\WiFi\Parser\Iw\ScanDumpParser;
use Sanchescom\WiFi\Shell\Command;
use Sanchescom\WiFi\Shell\CommandResult;
use Sanchescom\WiFi\Shell\CommandRunner;

/**
 * Scans over and over from a moving car. Times are from a Raspberry Pi 4
 * joined to a phone: the popular channels take 0.8 s, all of them 4 s and
 * more, so all are scanned only now and then.
 *
 * Every `iw` runs under `timeout`: on that Pi `iw scan` now and then never
 * returned, and a recorder without a limit stood still for minutes.
 */
final class Recorder
{
    private const POPULAR = [2412, 2437, 2462, 5180, 5200, 5220, 5240, 5745, 5765, 5785, 5805];
    private const ALL_CHANNELS_EVERY = 10;
    private const BUSY_TRIES = 20;

    private bool $popularOnly = true;
    private int $scans = 0;
    private readonly string $iw;

    public function __construct(
        private readonly CommandRunner $runner,
        private readonly string $device,
        private readonly string $boot,
        private readonly int $busyPauseMs = 300,
    ) {
        $this->iw = (new ToolPath($runner))->require('iw');
    }

    /** @throws PermissionDenied when `iw` may not scan */
    public function scan(): Scan
    {
        $all = !$this->popularOnly || ++$this->scans % self::ALL_CHANNELS_EVERY === 0;
        $channels = $all ? [] : ['freq', ...array_map(strval(...), self::POPULAR)];

        for ($try = 1;; $try++) {
            $started = hrtime(true) / 1e9;
            $command = $this->command(10, 'scan', ...$channels);
            $result = $this->runner->run($command);

            if ($result->isSuccessful()) {
                break;
            }

            if (self::says($result, '(-1)')) {
                throw new PermissionDenied($command, $result, 'Scanning with iw needs root: run it with sudo.');
            }

            if ($channels !== [] && self::says($result, '(-22)')) {
                // This radio does not know some of these channels, as on a 2.4 GHz-only board.
                $this->popularOnly = false;
                $channels = [];

                continue;
            }

            if (!self::says($result, '(-16)') || $try >= self::BUSY_TRIES) {
                break; // Only "busy" is worth waiting for: NetworkManager scans on its own. A hung iw says nothing.
            }

            usleep($this->busyPauseMs * 1000);
        }

        $ended = hrtime(true) / 1e9;
        $sightings = [];

        if ($result->isSuccessful()) {
            $dump = $this->runner->run($this->command(5, 'scan', 'dump'));
            $result = $dump;
            $heardWithin = ($ended - $started) * 1000 + 400;

            // The dump remembers earlier scans too, and by now the car is elsewhere.
            $sightings = array_values(array_filter(
                (new ScanDumpParser())->parse($dump->isSuccessful() ? $dump->stdout : ''),
                static fn (Sighting $sighting): bool => $sighting->ageMs <= $heardWithin,
            ));
        }

        return new Scan($this->boot, $ended, microtime(true), $result->isSuccessful(), $sightings);
    }

    private function command(int $seconds, string ...$arguments): Command
    {
        return new Command(
            'timeout',
            ['-k', '1', (string) $seconds, $this->iw, 'dev', $this->device, ...array_values($arguments)],
            ['LC_ALL' => 'C'],
        );
    }

    /** iw prints the kernel's error number: "command failed: Device or resource busy (-16)". */
    private static function says(CommandResult $result, string $number): bool
    {
        return str_contains($result->stderr . $result->stdout, $number);
    }
}
