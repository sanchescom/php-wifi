<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Parser\Windows;

use Sanchescom\WiFi\Value\Band;
use Sanchescom\WiFi\Value\Bssid;
use Sanchescom\WiFi\Value\Device;
use Sanchescom\WiFi\Value\Signal;

/**
 * Parses `netsh wlan show interfaces`. When the interface is disconnected
 * (`State : disconnected`) it prints no `BSSID` or `SSID` line, so both stay
 * null, and so do the channel and the signal. Newer Windows 11 prints `AP BSSID`.
 */
final class InterfacesParser
{
    private const FIELD = '/^\s*(?:AP )?(Name|State|BSSID|SSID|Channel|Band|Signal)\s*: ?(.+?)\r?$/m';

    /** @param Device|null $only the one adapter to read, when there may be several */
    public function parse(string $output, ?Device $only = null): InterfaceInfo
    {
        if ($only !== null) {
            $output = implode('', array_filter(
                preg_split('/^(?=\s*Name\s*:)/m', $output) ?: [],
                static fn (string $block): bool => preg_match('/^\s*Name\s*:\s*(.+?)\s*$/m', $block, $name) === 1
                    && mb_strtolower($name[1], 'UTF-8') === mb_strtolower($only->name, 'UTF-8'),
            ));
        }

        preg_match_all(self::FIELD, $output, $matches, PREG_SET_ORDER);

        $device = null;
        $bssid = null;
        $ssid = null;
        $channel = null;
        $band = null;
        $signal = null;
        $state = null;

        /** @var array<int, array{0: string, 1: string, 2: string}> $matches */
        foreach ($matches as [, $key, $raw]) {
            $value = trim($raw);
            match ($key) {
                'Name' => $device ??= new Device($value),
                'State' => $state ??= $value,
                'BSSID' => $bssid ??= Bssid::tryFrom($value),
                // A name may begin or end with a space.
                'SSID' => $ssid ??= $raw,
                'Channel' => $channel ??= is_numeric($value) ? (int) $value : null,
                'Band' => $band ??= Band::fromHint($value),
                'Signal' => $signal ??= Signal::fromQuality((float) $value),
                default => null,
            };
        }

        return new InterfaceInfo(
            $device,
            $bssid,
            $ssid,
            $channel,
            $channel === null ? null : $band ?? ($channel <= 14 ? Band::GHz2_4 : Band::GHz5),
            $signal,
            $state === 'connected',
        );
    }
}
