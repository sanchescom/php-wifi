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
    private const FIELD = '/^\s*(?:AP )?(Name|State|BSSID|SSID|Channel|Band|Signal)\s*:\s*(.+?)\s*$/m';

    public function parse(string $output): InterfaceInfo
    {
        preg_match_all(self::FIELD, $output, $matches, PREG_SET_ORDER);

        $device = null;
        $bssid = null;
        $ssid = null;
        $channel = null;
        $band = null;
        $signal = null;
        $state = null;

        /** @var array<int, array{0: string, 1: string, 2: string}> $matches */
        foreach ($matches as [, $key, $value]) {
            match ($key) {
                'Name' => $device ??= new Device($value),
                'State' => $state ??= $value,
                'BSSID' => $bssid ??= Bssid::tryFrom($value),
                'SSID' => $ssid ??= $value,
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
