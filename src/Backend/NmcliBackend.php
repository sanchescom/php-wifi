<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Backend;

use RuntimeException;
use Sanchescom\WiFi\Backend\Linux\ToolPath;
use Sanchescom\WiFi\Exception\CommandFailed;
use Sanchescom\WiFi\Exception\DeviceNotFound;
use Sanchescom\WiFi\Exception\NetworkNotFound;
use Sanchescom\WiFi\Exception\NoAddress;
use Sanchescom\WiFi\Exception\PermissionDenied;
use Sanchescom\WiFi\Exception\UnsupportedOperation;
use Sanchescom\WiFi\Exception\WiFiException;
use Sanchescom\WiFi\Exception\WrongPassphrase;
use Sanchescom\WiFi\Parser\Iw\LinkParser;
use Sanchescom\WiFi\Parser\Nmcli\ConnectionListParser;
use Sanchescom\WiFi\Parser\Nmcli\DeviceListParser;
use Sanchescom\WiFi\Parser\Nmcli\ListParser;
use Sanchescom\WiFi\Parser\Nmcli\TerseLine;
use Sanchescom\WiFi\Shell\Command;
use Sanchescom\WiFi\Shell\CommandResult;
use Sanchescom\WiFi\Shell\CommandRunner;
use Sanchescom\WiFi\Shell\Os;
use Sanchescom\WiFi\Value\Band;
use Sanchescom\WiFi\Value\Credentials;
use Sanchescom\WiFi\Value\Device;
use Sanchescom\WiFi\Value\Hotspot;
use Sanchescom\WiFi\Value\HotspotConfig;
use Sanchescom\WiFi\Value\KnownNetwork;
use Sanchescom\WiFi\Value\Link;
use Sanchescom\WiFi\Value\NetworkCollection;

/**
 * Linux backend driving NetworkManager through `nmcli`. Every invocation
 * carries `LC_ALL=C` so parser output stays locale-independent: `LANG=C`
 * alone loses to an `LC_ALL` inherited from the caller's environment.
 */
final class NmcliBackend implements Backend, SupportsKnownNetworks, SupportsHotspot, SupportsLink, SupportsRescan
{
    private const HOTSPOT_CONNECTION_NAME = 'Hotspot';

    private const CAPTIVE_PORTAL_FILE = 'php-wifi-captive.conf';

    /** Long enough for NetworkManager to ask for a refused passphrase again; see {@see self::connectFailure()}. */
    private const JOIN_WITH_PASSPHRASE_SECONDS = '15';

    /**
     * $dnsmasqSharedDirectory is where NetworkManager's own `dnsmasq` — the
     * one it runs for a shared connection, a hotspot among them — reads
     * extra configuration from.
     */
    public function __construct(
        private readonly CommandRunner $runner,
        private readonly string $dnsmasqSharedDirectory = '/etc/NetworkManager/dnsmasq-shared.d',
    ) {
    }

    public function scan(): NetworkCollection
    {
        $command = new Command(
            'nmcli',
            [
                '--terse',
                '--fields',
                'active,ssid,bssid,mode,chan,freq,signal,security,wpa-flags,rsn-flags',
                'device',
                'wifi',
                'list',
            ],
            ['LC_ALL' => 'C'],
        );

        $result = $this->run($command);

        return new NetworkCollection((new ListParser())->parse($result->stdout));
    }

    /**
     * NetworkManager lets root and whoever sits at the desktop start a scan. Anyone else, over SSH for one,
     * gets the old list from `--rescan yes` too, with exit 0 and no word about it, so the right is asked for.
     */
    public function rescan(): bool
    {
        $rights = $this->runner->run(new Command(
            'nmcli',
            ['--terse', '--fields', 'PERMISSION,VALUE', 'general', 'permissions'],
            ['LC_ALL' => 'C'],
        ));

        if (!str_contains($rights->stdout, 'org.freedesktop.NetworkManager.wifi.scan:yes')) {
            return false;
        }

        return $this->runner->run(new Command(
            'nmcli',
            ['--terse', '--fields', 'SSID', 'device', 'wifi', 'list', '--rescan', 'yes'],
            ['LC_ALL' => 'C'],
        ))->isSuccessful();
    }

    /**
     * With a passphrase, the secret goes on stdin, never in argv: `--ask`
     * makes `nmcli` prompt for the missing secret on its standard input,
     * which is where {@see Command::$stdin} (marked
     * {@see Command::$stdinIsSecret}) delivers it — no `password` argument
     * is ever built. `Credentials::none()` keeps the exact command this
     * backend has always run: no `--ask`, no stdin.
     *
     * Measured on real hardware: `--ask` only prompts when nmcli has no
     * secret of its own already. A saved profile for this SSID that already
     * holds a (possibly stale) passphrase makes nmcli connect with that
     * stored secret and ignore whatever arrives on stdin — a freshly typed,
     * corrected passphrase would then silently never take effect. nmcli picks
     * that profile by its SSID, whatever it is called: Raspberry Pi Imager
     * names it `netplan-wlan0-<SSID>`. So a join with a passphrase is made
     * under a profile name of its own, which makes nmcli create a new profile
     * and ask for the secret.
     *
     * Older profiles for the SSID are deleted only once that has worked, and
     * the new one then takes the SSID as its name; if it fails, the new one is
     * deleted and the old ones stay, so a mistyped passphrase neither costs a
     * working profile nor leaves one NetworkManager would keep retrying.
     * Other settings an old profile held (static IP, autoconnect) are lost on
     * success. None of the housekeeping commands can fail the join.
     */
    public function connect(string $ssid, Credentials $credentials, Device $device): void
    {
        $arguments = ['-w', '10'];
        $stdin = null;
        $stdinIsSecret = false;
        $oldProfiles = [];
        $temporaryName = null;

        if ($credentials->password !== null) {
            $profiles = $this->wifiProfiles($this->runner->run($this->profileListCommand()));
            $oldProfiles = $this->profilesForSsid($profiles, $ssid);
            $temporaryName = 'php-wifi-' . self::uuid();
            $arguments = ['-w', self::JOIN_WITH_PASSPHRASE_SECONDS, '--ask'];
            $stdin = $credentials->password . "\n";
            $stdinIsSecret = true;
        }

        $arguments = [...$arguments, 'device', 'wifi', 'connect', $ssid, 'ifname', $device->name];

        if ($temporaryName !== null) {
            $arguments = [...$arguments, 'name', $temporaryName];
        }

        try {
            $this->run(new Command('nmcli', $arguments, ['LC_ALL' => 'C'], [], $stdin, $stdinIsSecret));
        } catch (CommandFailed $exception) {
            if ($temporaryName !== null) {
                $this->deleteWifiProfiles($temporaryName);
            }

            throw $exception instanceof PermissionDenied ? $exception : self::connectFailure($ssid, $exception);
        }

        if ($temporaryName !== null) {
            foreach ($oldProfiles as $uuid) {
                $this->runner->run($this->deleteCommand($uuid));
            }

            $this->runner->run(new Command(
                'nmcli',
                ['connection', 'modify', 'id', $temporaryName, 'connection.id', $ssid],
                ['LC_ALL' => 'C'],
            ));
        }
    }

    /**
     * Names the reason a join failed, where `nmcli` gives one away:
     *
     * - "No network with SSID … found" is {@see NetworkNotFound}.
     * - A wrong passphrase has no message of its own. NetworkManager asks for
     *   the secret a second time ("Passwords or encryption keys are required
     *   …" — the first request is worded differently) and `nmcli` then runs
     *   into its `-w` timeout and exits 3. The second request came 8 to over
     *   10 seconds in (measured on the Pi), which is why a join with a
     *   passphrase waits longer than one without. That request, or "Secrets
     *   were required, but not provided", is read as {@see WrongPassphrase}.
     * - "IP configuration could not be reserved" is {@see NoAddress}.
     *
     * Anything else stays the {@see CommandFailed} it was.
     */
    private static function connectFailure(string $ssid, CommandFailed $exception): WiFiException
    {
        $output = $exception->result->stdout . "\n" . $exception->result->stderr;

        if (str_contains($output, 'No network with SSID')) {
            return NetworkNotFound::bySsid($ssid);
        }

        if (
            str_contains($output, 'Passwords or encryption keys are required')
            || str_contains($output, 'Secrets were required, but not provided')
        ) {
            return WrongPassphrase::forNetwork($ssid, $exception->command, $exception->result);
        }

        if (str_contains($output, 'IP configuration could not be reserved')) {
            return NoAddress::forNetwork($ssid, $exception->command, $exception->result);
        }

        return $exception;
    }

    public function disconnect(Device $device): void
    {
        $this->run(new Command('nmcli', ['device', 'disconnect', $device->name], ['LC_ALL' => 'C']));
    }

    public function detectDevice(): Device
    {
        $command = new Command('nmcli', ['-t', '-f', 'DEVICE,TYPE', 'device'], ['LC_ALL' => 'C']);
        $result = $this->run($command);

        return (new DeviceListParser())->parse($result->stdout)
            ?? throw DeviceNotFound::onThisSystem('nmcli reported no Wi-Fi device');
    }

    /**
     * Through `iw`, not `nmcli`: `nmcli device wifi list` prints what the last
     * scan heard, which can be half a minute old, and only as a percentage.
     */
    public function link(): ?Link
    {
        $iw = (new ToolPath($this->runner))->require('iw');

        return (new LinkParser())->parse(
            $this->run(new Command($iw, ['dev', $this->detectDevice()->name, 'link']))->stdout,
        );
    }

    /** @return list<KnownNetwork> */
    public function knownNetworks(): array
    {
        $command = new Command(
            'nmcli',
            ['-t', '-f', 'NAME,TYPE,DEVICE,ACTIVE', 'connection', 'show'],
            ['LC_ALL' => 'C'],
        );

        $result = $this->run($command);

        return array_map(
            fn (KnownNetwork $known): KnownNetwork => new KnownNetwork(
                $known->name,
                $this->resolveSsid($known->name) ?? $known->ssid,
                $known->device,
                $known->active,
            ),
            (new ConnectionListParser())->parse($result->stdout),
        );
    }

    /**
     * The list mode of `nmcli connection show` cannot emit 802-11-wireless.ssid; one call per profile can.
     * Called once per profile from knownNetworks(), this makes that method cost N+1 nmcli commands for N profiles.
     */
    private function resolveSsid(string $name): ?string
    {
        $command = new Command(
            'nmcli',
            ['-g', '802-11-wireless.ssid', 'connection', 'show', $name],
            ['LC_ALL' => 'C'],
        );

        try {
            $ssid = trim($this->run($command)->stdout);
        } catch (PermissionDenied $exception) {
            throw $exception;
        } catch (CommandFailed) {
            return null;
        }

        return $ssid === '' ? null : $ssid;
    }

    /**
     * Deletes the saved Wi-Fi profile(s) for the SSID $ssidOrName or, when
     * there are none, those with that name or UUID, each by its UUID. The SSID
     * goes first because a profile's name need not be its network's:
     * Raspberry Pi Imager's are called `netplan-wlan0-<SSID>`. By
     * UUID because `nmcli connection delete <name>` matches every profile of
     * that name whatever its type, so a VPN or a wired profile that happens
     * to share a Wi-Fi network's name would go with it.
     *
     * @throws NetworkNotFound when no saved Wi-Fi profile has that SSID or name
     */
    public function forget(string $ssidOrName): void
    {
        $profiles = $this->wifiProfiles($this->run($this->profileListCommand()));
        $uuids = $this->profilesForSsid($profiles, $ssidOrName) ?: self::profilesNamed($profiles, $ssidOrName);

        if ($uuids === []) {
            throw NetworkNotFound::notSaved($ssidOrName);
        }

        foreach ($uuids as $uuid) {
            $this->run($this->deleteCommand($uuid));
        }
    }

    /** Deletes every Wi-Fi profile named $name, by UUID. Never throws: there usually is none. */
    private function deleteWifiProfiles(string $name): void
    {
        $profiles = $this->wifiProfiles($this->runner->run($this->profileListCommand()));

        foreach (self::profilesNamed($profiles, $name) as $uuid) {
            $this->runner->run($this->deleteCommand($uuid));
        }
    }

    /** A random (version 4) UUID. */
    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    private function profileListCommand(): Command
    {
        return new Command('nmcli', ['-t', '-f', 'NAME,UUID,TYPE', 'connection', 'show'], ['LC_ALL' => 'C']);
    }

    private function deleteCommand(string $uuid): Command
    {
        return new Command('nmcli', ['connection', 'delete', 'uuid', $uuid], ['LC_ALL' => 'C']);
    }

    /**
     * @param CommandResult $listing the result of {@see self::profileListCommand()}; a failed one lists nothing
     * @return array<string, string> the name of every Wi-Fi profile, by UUID
     */
    private function wifiProfiles(CommandResult $listing): array
    {
        $profiles = [];

        foreach ($listing->isSuccessful() ? (preg_split('/\r?\n/', $listing->stdout) ?: []) : [] as $line) {
            $fields = TerseLine::split($line);

            if (count($fields) === 3 && $fields[2] === '802-11-wireless') {
                $profiles[$fields[1]] = $fields[0];
            }
        }

        return $profiles;
    }

    /**
     * @param array<string, string> $profiles
     * @return list<string> the UUID of every profile whose name, or own UUID, is $nameOrUuid
     */
    private static function profilesNamed(array $profiles, string $nameOrUuid): array
    {
        return array_keys(array_filter(
            $profiles,
            static fn (string $name, string $uuid): bool => $name === $nameOrUuid || $uuid === $nameOrUuid,
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /**
     * One `nmcli` call per profile: the listing cannot print an SSID. A
     * profile whose SSID cannot be read never matches, because what matches
     * gets deleted; nor does an access point's, this device's own hotspot.
     *
     * @param array<string, string> $profiles
     * @return list<string> the UUID of every profile that joins $ssid
     */
    private function profilesForSsid(array $profiles, string $ssid): array
    {
        $uuids = [];

        foreach (array_keys($profiles) as $uuid) {
            $result = $this->runner->run(new Command(
                'nmcli',
                [
                    '-e', 'no', '-g', '802-11-wireless.mode,802-11-wireless.ssid',
                    'connection', 'show', 'uuid', $uuid,
                ],
                ['LC_ALL' => 'C'],
            ));
            [$mode, $profileSsid] = [...explode("\n", $result->stdout), '', ''];

            if ($result->isSuccessful() && $mode !== 'ap' && $profileSsid === $ssid) {
                $uuids[] = $uuid;
            }
        }

        return $uuids;
    }

    /**
     * The passphrase goes to `nmcli` on stdin, never in argv. `nmcli device
     * wifi hotspot` has no way to do that — its `password` is an argument —
     * so the hotspot is raised in two steps instead: `connection add`
     * creates the access-point profile with no passphrase in it, and
     * `--ask connection up` activates it, at which point NetworkManager asks
     * for the missing secret and `--ask` reads it from standard input, the
     * same mechanism {@see self::connect()} uses. Measured on the Pi: the
     * access point comes up and NetworkManager stores the passphrase in the
     * profile, as `device wifi hotspot` did.
     *
     * Any Wi-Fi profile already called "Hotspot" is deleted first, so there
     * is one such profile however often this is called, and a profile whose
     * activation fails is deleted again instead of being left behind. The
     * new profile is created with a UUID generated here and activated by
     * that UUID, never by its name.
     *
     * `nmcli` accepts a channel only together with a band, so a channel
     * given without one brings the band it belongs to
     * ({@see HotspotConfig::resolvedBand()}). There is no country to pass:
     * NetworkManager takes the regulatory domain from the system, so a
     * config that asks for one is refused instead of being silently ignored.
     *
     * @throws UnsupportedOperation for a 6 GHz band, or when $config names a country
     */
    public function startHotspot(HotspotConfig $config, Device $device): Hotspot
    {
        if ($config->country !== null) {
            throw new UnsupportedOperation(
                'NmcliBackend cannot set a hotspot country: NetworkManager uses the system regulatory domain'
                . ' (set it with "iw reg set ' . $config->country . '" or raspi-config).',
            );
        }

        $band = match ($config->resolvedBand()) {
            null => null,
            Band::GHz5 => 'a',
            Band::GHz2_4 => 'bg',
            Band::GHz6 => throw new UnsupportedOperation('NmcliBackend does not support a 6 GHz hotspot.'),
        };

        $settings = ['wifi.mode', 'ap'];

        if ($band !== null) {
            $settings = [...$settings, 'wifi.band', $band];
        }

        if ($config->channel !== null) {
            $settings = [...$settings, 'wifi.channel', (string) $config->channel];
        }

        // WPA2 with CCMP only, as `device wifi hotspot` sets it: left out,
        // NetworkManager would also offer WPA and TKIP.
        $settings = [
            ...$settings,
            'ipv4.method', 'shared', 'ipv6.method', 'ignore',
            'wifi-sec.key-mgmt', 'wpa-psk', 'wifi-sec.proto', 'rsn',
            'wifi-sec.pairwise', 'ccmp', 'wifi-sec.group', 'ccmp',
        ];

        $this->deleteWifiProfiles(self::HOTSPOT_CONNECTION_NAME);
        $this->setCaptivePortal($config->captivePortal);

        // The profile gets a UUID chosen here and is activated by it: "Hotspot" may also be the name of a
        // profile of another type, and the passphrase must reach this one and no other.
        $uuid = self::uuid();

        try {
            $this->run(new Command(
                'nmcli',
                [
                    'connection', 'add', 'type', 'wifi', 'ifname', $device->name,
                    'con-name', self::HOTSPOT_CONNECTION_NAME, 'autoconnect', 'no', 'ssid', $config->ssid,
                    '--', 'connection.uuid', $uuid, ...$settings,
                ],
                ['LC_ALL' => 'C'],
            ));
            $this->run(new Command(
                'nmcli',
                ['-w', '20', '--ask', 'connection', 'up', 'uuid', $uuid],
                ['LC_ALL' => 'C'],
                [],
                $config->password . "\n",
                true,
            ));
        } catch (CommandFailed $exception) {
            $this->runner->run($this->deleteCommand($uuid));

            throw $exception;
        } finally {
            // dnsmasq has read the file by now, or never will.
            $this->setCaptivePortal(false);
        }

        return new Hotspot(self::HOTSPOT_CONNECTION_NAME, $config->ssid, $device);
    }

    public function stopHotspot(): void
    {
        try {
            $this->run(new Command('nmcli', ['connection', 'down', self::HOTSPOT_CONNECTION_NAME], ['LC_ALL' => 'C']));
        } finally {
            $this->setCaptivePortal(false);
        }
    }

    /**
     * A captive portal needs every DNS name to resolve to this device.
     * NetworkManager starts the `dnsmasq` that serves the hotspot itself, so
     * the one line that does it goes into a file in the directory that
     * `dnsmasq` reads when it starts.
     *
     * That directory is read by the `dnsmasq` of every shared connection, not
     * only the hotspot's, so the file is there for as short a time as
     * possible: written just before the hotspot is activated and removed as
     * soon as the activation has returned, whatever its outcome — the
     * running `dnsmasq` keeps what it read. A shared connection of another
     * kind that NetworkManager activates in that same moment would pick the
     * line up too; nothing here can prevent that. `stopHotspot()` and a start
     * without a portal remove a file a killed process may have left.
     *
     * @throws UnsupportedOperation when the file cannot be written, which takes root
     * @throws RuntimeException when the file cannot be removed again
     */
    private function setCaptivePortal(bool $enabled): void
    {
        $file = $this->dnsmasqSharedDirectory . '/' . self::CAPTIVE_PORTAL_FILE;

        if (!$enabled) {
            if (is_file($file) && !@unlink($file) && is_file($file)) {
                throw new RuntimeException(sprintf(
                    'Could not remove "%s". While it exists, every connection NetworkManager shares answers all'
                    . ' DNS queries with this device; delete it by hand.',
                    $file,
                ));
            }

            return;
        }

        if (@file_put_contents($file, 'address=/#/' . HotspotConfig::ADDRESS . "\n") === false) {
            throw new UnsupportedOperation(sprintf(
                'A captive portal on NmcliBackend needs to write "%s", which takes root.',
                $file,
            ));
        }
    }

    public function isHotspotActive(): bool
    {
        $command = new Command('nmcli', ['-t', '-f', 'NAME', 'connection', 'show', '--active'], ['LC_ALL' => 'C']);
        $result = $this->run($command);

        foreach (preg_split('/\r?\n/', $result->stdout) ?: [] as $line) {
            if ($line === self::HOTSPOT_CONNECTION_NAME) {
                return true;
            }
        }

        return false;
    }

    private function run(Command $command): CommandResult
    {
        $result = $this->runner->run($command);

        if ($result->isSuccessful()) {
            return $result;
        }

        if (PermissionDenied::looksLike($result)) {
            throw PermissionDenied::fromResult($command, $result, Os::Linux);
        }

        throw CommandFailed::fromResult($command, $result, Os::Linux);
    }
}
