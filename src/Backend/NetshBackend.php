<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Backend;

use Closure;
use Sanchescom\WiFi\Backend\Windows\ProfileFile;
use Sanchescom\WiFi\Exception\CommandFailed;
use Sanchescom\WiFi\Exception\DeviceNotFound;
use Sanchescom\WiFi\Exception\PermissionDenied;
use Sanchescom\WiFi\Parser\Windows\InterfaceInfo;
use Sanchescom\WiFi\Parser\Windows\InterfacesParser;
use Sanchescom\WiFi\Parser\Windows\NetworksParser;
use Sanchescom\WiFi\Shell\Command;
use Sanchescom\WiFi\Shell\CommandResult;
use Sanchescom\WiFi\Shell\CommandRunner;
use Sanchescom\WiFi\Shell\Os;
use Sanchescom\WiFi\Value\Credentials;
use Sanchescom\WiFi\Value\Device;
use Sanchescom\WiFi\Value\Link;
use Sanchescom\WiFi\Value\Network;
use Sanchescom\WiFi\Value\NetworkCollection;
use Sanchescom\WiFi\Value\Security;

/**
 * Windows backend driving Wi-Fi through `netsh`. Joining a network goes
 * through a temporary profile file (see `Windows\ProfileFile`) because
 * `netsh wlan connect` can only join a network that already has a saved
 * profile.
 */
final class NetshBackend implements Backend, SupportsLink, SupportsRescan
{
    /**
     * The one kind of composite command allowed: it contains no user data, only a
     * constant code-page switch (so netsh prints UTF-8) chained with the
     * scan command via cmd's `&`.
     *
     * @var list<string>
     */
    private const NETWORKS_COMMAND_ARGUMENTS = ['/c', 'chcp 65001 >nul & netsh wlan show networks mode=Bssid'];

    /** The other one, for the same reason: names have to match those of the scan. @var list<string> */
    private const INTERFACES_COMMAND_ARGUMENTS = ['/c', 'chcp 65001 >nul & netsh wlan show interfaces'];

    /** How often connect() looks, once a second, whether Windows has joined the network. */
    private const JOIN_ATTEMPTS = 15;

    private readonly Closure $sleep;

    public function __construct(
        private readonly CommandRunner $runner,
        private readonly ?string $profileDirectory = null,
        ?Closure $sleep = null,
    ) {
        $this->sleep = $sleep ?? static function (int $seconds): void {
            sleep($seconds);
        };
    }

    public function scan(): NetworkCollection
    {
        $networksResult = $this->run(new Command('cmd', self::NETWORKS_COMMAND_ARGUMENTS));
        $networks = (new NetworksParser())->parse($networksResult->stdout);

        $connectedBssid = $this->interfaces()->connectedBssid;

        if ($connectedBssid !== null) {
            $networks = array_map(
                static fn (Network $network): Network => $network->bssid?->equals($connectedBssid) === true
                    ? $network->withConnected(true)
                    : $network,
                $networks,
            );
        }

        return new NetworkCollection($networks);
    }

    public function connect(string $ssid, Credentials $credentials, Device $device): void
    {
        $security = Security::Unknown;

        foreach ($this->scan() as $network) {
            if ($network->ssid === $ssid) {
                $security = $network->security;
                break;
            }
        }

        $profile = new ProfileFile($ssid, $security, $this->profileDirectory);

        try {
            $path = $profile->create($credentials->password ?? '');

            $this->run(new Command('netsh', ['wlan', 'add', 'profile', 'filename=' . $path]));
            $connect = new Command('netsh', [
                'wlan',
                'connect',
                'interface=' . $device->name,
                'ssid=' . $ssid,
                'name=' . $ssid,
            ]);
            $this->run($connect);
        } finally {
            $profile->delete();
        }

        $this->awaitJoin($ssid, $device, $connect);
    }

    /**
     * `netsh wlan connect` only hands the request over and exits 0, whatever becomes of it. Twice in a
     * row, since a computer that was on this network already may still say so for a moment.
     *
     * @throws CommandFailed when Windows is not on the network in time
     */
    private function awaitJoin(string $ssid, Device $device, Command $connect): void
    {
        $seen = 0;

        for ($attempt = 0; $attempt < self::JOIN_ATTEMPTS; $attempt++) {
            ($this->sleep)(1);
            $info = $this->interfaces($device);
            $seen = $info->connected && $info->connectedSsid === $ssid ? $seen + 1 : 0;

            if ($seen === 2) {
                return;
            }
        }

        throw CommandFailed::despiteZeroExit($connect, new CommandResult(0, '', sprintf(
            'Windows did not join "%s" within %d seconds. Check the passphrase and that the network is in range.',
            $ssid,
            self::JOIN_ATTEMPTS,
        )), Os::Windows);
    }

    private function interfaces(?Device $only = null): InterfaceInfo
    {
        return (new InterfacesParser())->parse(
            $this->run(new Command('cmd', self::INTERFACES_COMMAND_ARGUMENTS))->stdout,
            $only,
        );
    }

    public function disconnect(Device $device): void
    {
        $this->run(new Command('netsh', ['wlan', 'disconnect', 'interface=' . $device->name]));
    }

    public function detectDevice(): Device
    {
        return $this->interfaces()->device
            ?? throw DeviceNotFound::onThisSystem('netsh wlan show interfaces listed no wireless interface');
    }

    public function link(): ?Link
    {
        $info = $this->interfaces();

        return $info->connectedBssid === null || $info->signal === null
            ? null
            : new Link($info->signal, $info->band, $info->channel);
    }

    public function rescan(): bool
    {
        return $this->runner->run(new Command('powershell', [
            '-NoProfile',
            '-ExecutionPolicy',
            'Bypass',
            '-File',
            dirname(__DIR__, 2) . '/bin/wifi-rescan.ps1',
        ]))->isSuccessful();
    }

    private function run(Command $command): CommandResult
    {
        $result = $this->runner->run($command);

        if ($result->isSuccessful()) {
            return $result;
        }

        if (PermissionDenied::looksLike($result)) {
            throw PermissionDenied::fromResult($command, $result, Os::Windows);
        }

        throw CommandFailed::fromResult($command, $result, Os::Windows);
    }
}
