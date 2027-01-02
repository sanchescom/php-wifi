# Roadmap

Planned work for php-wifi, in the order it should ship, and why. See
CHANGELOG.md for what has already landed.

## 2.1 — shipped

See CHANGELOG.md. Left open from the 2.1 list: nothing.

## 3.0 — shipped

See CHANGELOG.md and UPGRADE.md. The object API, value objects, known
networks, hotspot support and the provisioning demo are the 3.0 release;
nothing from the old "3.0" list on this page is left open.

## 3.1 — shipped

See CHANGELOG.md and UPGRADE.md. `WiFi::connectTo()`, `--password-file`/stdin
for the CLI, `wifi list --json`, real SSIDs for known networks, and a
provisioning demo that caches its pre-hotspot scan and stops itself are the
3.1 release; nothing from the old "3.1 candidates" list on this page is left
open.

## 3.2 — shipped

See CHANGELOG.md and UPGRADE.md. `WpaCliBackend` (the `wpa_supplicant`/
`wpa_cli` backend for NetworkManager-free machines) with automatic selection
via `BackendFactory::forLinux()`, the connect passphrase off both Linux
backends' argv, and `Watchdog`/`wifi watch` are the 3.2 release; nothing from
the old "3.2 candidates" list on this page is left open except what moves to
3.3.0 below.

## 3.2.5 — shipped

See CHANGELOG.md and UPGRADE.md. Runtime files out of `/tmp`, the stale
watchdog state and the pid-file race, `NmcliBackend` deleting profiles by
UUID, `wifi forget`'s own message, the CLI test for the `hotspot_busy` log
line and `actions/checkout@v5` are the 3.2.5 release, with the live run of the
provisioning demo on `WpaCliBackend` and the three defects it found. Left
open: `wifi-watch.service` stops `hostapd`, `dnsmasq` and the DHCP client when
the unit restarts on `WpaCliBackend` (see "Not verified" in
docs/verified-on.md).

## 3.3.0 — shipped

See CHANGELOG.md, UPGRADE.md and docs/verified-on.md. `wifi provision`, the
`Provision\Portal` handlers, typed failure reasons, the hotspot channel and
country, and the hotspot passphrase off `nmcli`'s arguments are the 3.3.0
release. Three things differ from the plan that stood here:

- The hotspot passphrase for `nmcli` goes through `nmcli --ask connection up`
  on stdin, not through a keyfile. A keyfile needs root, which the old demo's
  `www-data` does not have.
- The QR code is drawn by `qrencode` when it is installed; there is no
  encoder in the library.
- `<name>.local` is the hostname `avahi-daemon` already publishes. Nothing is
  renamed or published by the library.

Left open:

- An Android phone on the setup hotspot. An iPhone opened the page by itself
  on both backends; Android's check is answered the same way but was not run.
- `wifi-watch.service` stops `hostapd`, `dnsmasq` and the DHCP client when the
  unit restarts on `WpaCliBackend` (see "Not verified" for 3.2.5 in
  docs/verified-on.md).
- `wifi watch` raises a hotspot with no page on it. Serving the setup page
  from the watchdog's hotspot would close the loop.

## 3.3.1 — shipped

See CHANGELOG.md, UPGRADE.md and docs/verified-on.md. Joining a network whose
profile Raspberry Pi Imager wrote, hidden networks on `WpaCliBackend`, the
WPA3 label, and reasons that got lost. Left open:

- A WPA3-only network on `WpaCliBackend` is refused with a reason, not joined.
  SAE needs the passphrase itself, and the backend hands over a derived key.
- A hidden network on `NmcliBackend`: not established either way.

## 3.4.0 — shipped

See CHANGELOG.md and docs/verified-on.md. `wifi heatmap` and `WiFi::link()`.
`wifi doctor`, planned under this number, moved on. Left open:

- With two Wi-Fi adapters `link()` asks the one the other commands use, even
  if the other one is connected.
- The page has not been run in a browser on a Linux desktop.

## 3.5.0 — shipped

See CHANGELOG.md and docs/verified-on.md. `wifi wardrive`. It went ahead of
`wifi doctor` because far more people search for wardriving. Left open:

- A drive with the released command. The one behind the map used a prototype.
- A USB GPS receiver, for a drive without a phone.

## 3.6.0 — shipped

See CHANGELOG.md and docs/verified-on.md. `wifi scanner`, and Windows verified for
the first time in the 3.x line. It went ahead of `wifi doctor` because far more
people search for a scanner. Left open:

- Windows in another language than English, and Windows 11.
- On Windows a failed join does not say why, and leaves its profile saved in
  place of the one that was there.

## 3.7.0 — shipped

See CHANGELOG.md and docs/verified-on.md. `wifi wardrive upload` sends a drive to
[wigle.net](https://wigle.net/), and the scanner goes by the strongest of the last
three readings.

## Next, by what people search for

1. **Who is on my Wi-Fi**: the devices in the network with their address, and their
   name and maker where those can be found out. Linux, macOS and Windows.
2. **`wifi doctor`**, below.

## Later — `wifi doctor` and events

- **`wifi doctor`**: explains why a device cannot get online, with the fix for
  each finding. Checks: rfkill block, unset country code, missing `netdev`
  membership, NetworkManager and `wpa_supplicant` fighting over the radio,
  wrong passphrase, no DHCP lease, weak signal. Each one comes from something
  the 3.2 live runs actually hit.
- **Events**: `WiFi::onEvent()` and `wifi events` — connected, disconnected,
  roamed, signal dropped — through `wpa_cli -a` and `nmcli monitor`.
- **An example with [femus](https://github.com/femus/femus)**: a button held
  for three seconds starts `wifi provision`, and an LED shows the state —
  blinking while the hotspot is up, solid when connected, fast on a failure.
  php-wifi does not depend on femus; the example only listens to the events.

## Later — `EspAtBackend` (experimental)

php-wifi through an ESP8266 (ESP-01S) running AT firmware over a serial port.
The AT commands map almost one to one onto `Backend`: `AT+CWLAP` (scan, with
real SSIDs, BSSIDs, RSSI and channel), `AT+CWJAP`/`AT+CWQAP`
(connect/disconnect), `AT+CWSAP` (hotspot) and `AT+CWLIF` (attached stations,
for the watchdog).

- **Real SSIDs on macOS**, through a USB-TTL adapter — without the signed
  CoreWLAN helper this page declines below.
- **Wi-Fi for devices without Linux**, such as femus projects on an Arduino.
- **A second radio for a Pi**, so the setup hotspot can stay up while `wlan0`
  joins the network.
- Caveat: the module joins the network, not the computer it is attached to —
  a different meaning of "connected", to be named clearly in the API and the
  docs.
- First step: read the module's firmware version (`AT+GMR`); ESP-01S boards
  often ship an old AT firmware that needs reflashing.

## On demand

Not scheduled until someone asks for them.

- **WPA3/SAE on either Linux backend.** Neither `NmcliBackend`'s hotspot nor
  `WpaCliBackend` (`connect()` or its `HostapdConfig` hotspot) offers
  anything beyond WPA2-PSK.
- **IPv6 configuration.** Both Linux backends only ever configure IPv4 — DHCP
  after `WpaCliBackend::connect()` associates, and the fixed `10.42.0.0/24`
  hotspot subnet on both backends.

## Declined

- **macOS CoreWLAN helper.** The only way to get real SSIDs and BSSIDs on
  macOS 14+ is a small signed Swift helper that talks to CoreWLAN and returns
  JSON; that is a different, platform-specific project. php-wifi ships the
  best `system_profiler` can do and says so. `EspAtBackend` would offer
  real SSIDs on macOS through hardware instead.
- **A web dashboard.** A permanent web UI that can change Wi-Fi needs root
  and becomes the device's biggest attack surface: authentication, CSRF,
  HTTPS and rate limiting make it a product of its own. RaspAP and Cockpit
  already do this. php-wifi's web surface is the setup page, which lives only
  while the setup hotspot is up, plus the reusable handlers 3.3.0 ships. A
  full device dashboard, with Wi-Fi as one panel among sensors and relays,
  belongs in [femus](https://github.com/femus/femus).
- **CLI split.** `bin/wifi` pulls `splitbrain/php-cli` and
  `phplucidframe/console-table` into every install of the library. Splitting
  it into its own package would remove that, but no user has asked, and it
  would cost a second release process for a low-traffic CLI.
