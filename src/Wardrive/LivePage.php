<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Wardrive;

use Sanchescom\WiFi\Provision\Response;
use Sanchescom\WiFi\Shell\Command;
use Sanchescom\WiFi\Shell\CommandRunner;
use Sanchescom\WiFi\Value\Band;
use Sanchescom\WiFi\Value\Security;

/** The page a phone in the car shows while `wifi wardrive record` runs: is it recording, and what has it caught. */
final readonly class LivePage
{
    private const STALE_SECONDS = 20;
    private const NEWEST = 40;

    public function __construct(private string $file, private CommandRunner $runner)
    {
    }

    /** @param float $now the monotonic clock, in seconds */
    public function handle(string $host, string $path, string $boot, float $now): Response
    {
        // By address or local name only: a web page elsewhere could point a domain of its own at this device
        // and read along through the phone's browser.
        if (preg_match('/^(\d{1,3}(\.\d{1,3}){3}|localhost|[a-z0-9-]+\.local)(:\d+)?$/i', $host) !== 1) {
            return Response::html('Open this page by the address of the device.', 403);
        }

        return $path === '/' ? Response::html($this->render($boot, $now)) : Response::html('Not found.', 404);
    }

    private function render(string $boot, float $now): string
    {
        $scans = $failed = $hearing = 0;
        $last = null;
        $networks = [];

        // ponytail: reads the whole recording on every refresh; a running summary if a day's drive gets slow.
        foreach (Recording::read($this->file) as $scan) {
            if ($scan->boot !== $boot) {
                continue;
            }

            $scans++;
            $failed += $scan->ok ? 0 : 1;
            $last = $scan->monotonic;
            $hearing = count($scan->sightings);

            foreach ($scan->sightings as $sighting) {
                $known = $networks[$sighting->bssid] ?? null;
                $networks[$sighting->bssid] = [
                    'ssid' => $sighting->ssid !== '' ? $sighting->ssid : ($known['ssid'] ?? ''),
                    'dbm' => max($sighting->dbm, $known['dbm'] ?? -999.0),
                    'band' => Band::fromFrequency($sighting->frequency)->value ?? '?',
                    'security' => $sighting->security,
                ];
            }
        }

        $open = count(array_filter($networks, static fn (array $n): bool => $n['security'] === Security::Open));
        $running = $last !== null && $now - $last < self::STALE_SECONDS;
        $rows = '';

        // First heard last: the newest are what the phone is looked at for.
        foreach (array_slice(array_reverse($networks), 0, self::NEWEST) as $network) {
            $rows .= sprintf(
                '<tr><td>%s<td>%s GHz %s<td>%d',
                $network['ssid'] === '' ? '<i>hidden</i>' : self::escape($network['ssid']),
                $network['band'],
                $network['security']->value,
                (int) round($network['dbm']),
            );
        }

        return strtr((string) file_get_contents(dirname(__DIR__, 2) . '/templates/wardrive-live.html'), [
            '{{count}}' => (string) count($networks),
            '{{class}}' => $running ? 'ok' : 'bad',
            '{{status}}' => ($running ? 'Recording' : 'NOT RECORDING') . ', last scan '
                . ($last === null ? 'never' : round($now - $last) . ' s ago'),
            '{{numbers}}' => sprintf(
                'Hearing now: %d · open: %d · scans: %d · failed: %d',
                $hearing,
                $open,
                $scans,
                $failed,
            ),
            '{{power}}' => $this->power(),
            '{{rows}}' => $rows,
        ]);
    }

    /** A power bank or a cable that is too weak stops a Raspberry Pi in the middle of a drive, so the page says so. */
    private function power(): string
    {
        $result = $this->runner->run(new Command('vcgencmd', ['get_throttled']));

        if (!$result->isSuccessful() || preg_match('/throttled=0x([0-9a-f]+)/', $result->stdout, $match) !== 1) {
            return '';
        }

        $flags = (int) hexdec($match[1]);

        return match (true) {
            ($flags & 0x1) !== 0 => '<p class="bad">Power: too low now, try another cable</p>',
            ($flags & 0x10000) !== 0 => '<p>Power: fine now, was too low before</p>',
            default => '<p class="ok">Power: fine</p>',
        };
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
