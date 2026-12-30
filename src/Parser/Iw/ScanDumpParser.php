<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Parser\Iw;

use Sanchescom\WiFi\Parser\WpaCli\Printf;
use Sanchescom\WiFi\Value\Security;
use Sanchescom\WiFi\Wardrive\Sighting;

/** Parses `iw dev <name> scan dump`: a `BSS <address>` line per access point, its details indented below. */
final class ScanDumpParser
{
    /** @return list<Sighting> */
    public function parse(string $output): array
    {
        $sightings = [];

        foreach (preg_split('/^(?=BSS [0-9a-f]{2}:)/m', $output) ?: [] as $block) {
            if (
                preg_match('/^BSS ((?:[0-9a-f]{2}:){5}[0-9a-f]{2})/', $block, $address) !== 1
                || preg_match('/^\tfreq: (\d+)/m', $block, $frequency) !== 1
                || preg_match('/^\tsignal: (-?[\d.]+) dBm/m', $block, $signal) !== 1
            ) {
                continue;
            }

            // iw escapes what is not printable ASCII; a hidden network is an empty name or one of zero bytes.
            $ssid = preg_match('/^\tSSID: (.*)$/m', $block, $name) === 1 ? Printf::decode($name[1]) : '';

            $sightings[] = new Sighting(
                $address[1],
                trim($ssid, "\0") === '' ? '' : $ssid,
                (int) $frequency[1],
                (float) $signal[1],
                self::security($block),
                preg_match('/^\tlast seen: (\d+) ms ago/m', $block, $age) === 1 ? (int) $age[1] : 0,
            );
        }

        return $sightings;
    }

    private static function security(string $block): Security
    {
        return match (true) {
            preg_match('/^\t\t \* Authentication suites:.*\bSAE\b/m', $block) === 1 => Security::WPA3,
            str_contains($block, "\n\tRSN:") => Security::WPA2,
            str_contains($block, "\n\tWPA:") => Security::WPA,
            preg_match('/^\tcapability:.*\bPrivacy\b/m', $block) === 1 => Security::WEP,
            default => Security::Open,
        };
    }
}
