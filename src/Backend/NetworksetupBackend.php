<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Backend;

use Sanchescom\WiFi\Exception\CommandFailed;
use Sanchescom\WiFi\Exception\DeviceNotFound;
use Sanchescom\WiFi\Exception\NetworkNotFound;
use Sanchescom\WiFi\Exception\PermissionDenied;
use Sanchescom\WiFi\Parser\Darwin\AirportParser;
use Sanchescom\WiFi\Parser\Darwin\HardwarePortsParser;
use Sanchescom\WiFi\Parser\Darwin\SystemProfilerParser;
use Sanchescom\WiFi\Shell\Command;
use Sanchescom\WiFi\Shell\CommandResult;
use Sanchescom\WiFi\Shell\CommandRunner;
use Sanchescom\WiFi\Shell\Os;
use Sanchescom\WiFi\Value\Band;
use Sanchescom\WiFi\Value\Credentials;
use Sanchescom\WiFi\Value\Device;
use Sanchescom\WiFi\Value\Link;
use Sanchescom\WiFi\Value\NetworkCollection;
use Sanchescom\WiFi\Value\Signal;

/**
 * macOS backend driving Wi-Fi through `networksetup` and `system_profiler`.
 * No known-networks or hotspot support is exposed on this platform.
 *
 * {@see self::link()} asks CoreWLAN through `osascript` instead: measured on
 * macOS, that takes under 0.1 s where `system_profiler` took 8, and unlike the
 * network's name the signal needs no Location Services.
 */
final class NetworksetupBackend implements Backend, SupportsLink
{
    /** Prints nothing when the radio is off or not connected: CoreWLAN then gives no channel, or an RSSI of 0. */
    private const LINK_SCRIPT = <<<'JS'
        ObjC.import("CoreWLAN");
        const wifi = $.CWWiFiClient.sharedWiFiClient.interface;
        const channel = wifi.isNil() ? null : wifi.wlanChannel;
        channel === null || channel.isNil() || Number(wifi.rssiValue) === 0 ? "" : JSON.stringify({
            dbm: Number(wifi.rssiValue), band: Number(channel.channelBand), channel: Number(channel.channelNumber)
        });
        JS;

    public function __construct(private readonly CommandRunner $runner)
    {
    }

    public function scan(): NetworkCollection
    {
        $result = $this->run(new Command('system_profiler', ['SPAirPortDataType']));

        $parser = SystemProfilerParser::looksLikeAirport($result->stdout)
            ? new AirportParser()
            : new SystemProfilerParser();

        return new NetworkCollection($parser->parse($result->stdout));
    }

    /**
     * `networksetup -setairportnetwork` exits 0 even when the join failed,
     * printing the reason on stdout instead: `Could not find network
     * <ssid>.` for an unknown SSID, or `Failed to join network <ssid>.`
     * (with an `apple80211API.error` line) for, e.g., a wrong passphrase.
     * The exit code alone is therefore not enough — the output has to be
     * inspected too.
     */
    public function connect(string $ssid, Credentials $credentials, Device $device): void
    {
        $arguments = ['-setairportnetwork', $device->name, $ssid];
        $secretIndexes = [];

        if ($credentials->password !== null) {
            $secretIndexes[] = count($arguments);
            $arguments[] = $credentials->password;
        }

        $command = new Command('networksetup', $arguments, secretIndexes: $secretIndexes);
        $result = $this->run($command);
        $output = $result->stderr . "\n" . $result->stdout;

        if (preg_match('/^Could not find network .*\.$/m', $output) === 1) {
            throw NetworkNotFound::bySsid($ssid);
        }

        if (
            preg_match('/^Failed to join network /m', $output) === 1
            || str_contains($output, 'apple80211API.error')
        ) {
            throw CommandFailed::despiteZeroExit($command, $result, Os::Darwin);
        }
    }

    /**
     * If the second `-setairportpower … on` call fails after the first
     * `off` call has already succeeded, the radio is left powered off and
     * the thrown `CommandFailed` names the `on` command, not the `off` one.
     */
    public function disconnect(Device $device): void
    {
        $this->run(new Command('networksetup', ['-setairportpower', $device->name, 'off']));
        $this->run(new Command('networksetup', ['-setairportpower', $device->name, 'on']));
    }

    public function detectDevice(): Device
    {
        $result = $this->run(new Command('networksetup', ['-listallhardwareports']));

        return (new HardwarePortsParser())->parse($result->stdout)
            ?? throw DeviceNotFound::onThisSystem('networksetup -listallhardwareports reported no Wi-Fi hardware port');
    }

    public function link(): ?Link
    {
        $output = $this->run(new Command('osascript', ['-l', 'JavaScript', '-e', self::LINK_SCRIPT]))->stdout;
        $link = json_decode($output, true);

        if (!is_array($link) || !is_int($link['dbm'] ?? null)) {
            return null;
        }

        // CWChannelBand: 1 is 2.4 GHz, 2 is 5 GHz, 3 is 6 GHz.
        $band = match ($link['band'] ?? null) {
            1 => Band::GHz2_4,
            2 => Band::GHz5,
            3 => Band::GHz6,
            default => null,
        };
        $channel = $link['channel'] ?? null;

        return new Link(Signal::fromDbm((float) $link['dbm']), $band, is_int($channel) ? $channel : null);
    }

    private function run(Command $command): CommandResult
    {
        $result = $this->runner->run($command);

        if ($result->isSuccessful()) {
            return $result;
        }

        if (PermissionDenied::looksLike($result)) {
            throw PermissionDenied::fromResult($command, $result, Os::Darwin);
        }

        throw CommandFailed::fromResult($command, $result, Os::Darwin);
    }
}
