<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Parser\Iw;

use Sanchescom\WiFi\Exception\UnsupportedOperation;
use Sanchescom\WiFi\Value\Band;
use Sanchescom\WiFi\Value\Link;
use Sanchescom\WiFi\Value\Signal;

/** Parses `iw dev <iface> link`; "Not connected." gives null. */
final class LinkParser
{
    public function parse(string $output): ?Link
    {
        if (preg_match('/^\s*signal:\s*(-?\d+)\s*dBm/m', $output, $signal) !== 1) {
            if (str_starts_with(ltrim($output), 'Connected to')) {
                throw new UnsupportedOperation('The Wi-Fi driver does not report the signal of the connection.');
            }

            return null;
        }

        // Newer versions of iw print the frequency as "5785.0".
        $frequency = preg_match('/^\s*freq:\s*(\d+)/m', $output, $matches) === 1 ? (int) $matches[1] : 0;
        $band = Band::fromFrequency($frequency);

        return new Link(Signal::fromDbm((float) $signal[1]), $band, $band?->channelForFrequency($frequency));
    }
}
