# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

## [3.7.0] - 2027-01-01

A drive goes to wigle.net with one command, and the scanner no longer changes its
advice after one bad reading. Run live on the maintainer's Raspberry Pi and against
wigle.net itself, see [docs/verified-on.md](docs/verified-on.md).

### Added
- **`wifi wardrive upload`** sends the file that `wifi wardrive map --wigle` wrote
  to wigle.net, under your account there.

### Fixed
- **`wifi scanner`: one bad reading no longer changes the advice.** The page goes
  by the strongest of the last three readings of an access point. The Raspberry
  Pi's own radio sometimes reports a strong one 30 to 40 dB too weak. Not on
  macOS, which does not tell access points apart.

## [3.6.0] - 2026-12-31

A Wi-Fi scanner that finds the least busy channel, and Windows works again. What
behaves differently on Windows is in [UPGRADE.md](UPGRADE.md#35--36). Run live on
the maintainer's Raspberry Pi, Mac and a Windows 10 computer, see
[docs/verified-on.md](docs/verified-on.md).

### Added
- **`wifi scanner`** opens a page with the networks around, how busy each channel
  is and which one to set on the router. `--once` prints one scan in the
  terminal. Linux, macOS and Windows.
- **`WiFi::rescan()`** makes the system look for networks before `scan()`, behind
  the new `Backend\SupportsRescan`. NetworkManager without the right to scan and
  Windows otherwise return what they heard last.
- **`WiFi::link()` on Windows**, and with it `wifi heatmap`.

### Fixed
- **Windows saw no networks at all on PHP 8.2.18, 8.3.6 and newer.** PHP began to
  escape `>` and `&` for `cmd.exe`, and every scan ended with "Parameter format
  not correct".
- **`NetshBackend::connect()` reported success before Windows had joined the
  network, and also when it never did.** `netsh` only hands the request over. A
  join that does not happen within 15 seconds is a `CommandFailed` now.
- **`NetshBackend::scan()` returns every access point of a network**, where it
  returned only the first one of each name.
- **macOS: the connected network is marked as connected** also when the system
  hides its name.
- A network name that is not valid UTF-8 no longer breaks the JSON of the setup
  page and of the scanner.

## [3.5.0] - 2026-12-30

Wardriving with a Raspberry Pi and a phone. Nothing breaks calling code. Run
live on the maintainer's Raspberry Pi, see
[docs/verified-on.md](docs/verified-on.md). Not run: the released command in a
moving car. The test drive was recorded with its prototype.

### Added
- **`wifi wardrive record`** (Linux, root) writes down every network the radio
  hears, with a page for the phone in the car. It goes on after a hung `iw`, a
  busy radio or a power cut.
- **`wifi wardrive map`** joins the recording with a GPX route from a phone into
  one HTML map. `--hide-home` leaves out both ends of the route, `--streets`
  draws the streets, `--wigle` writes a CSV file for wigle.net. It corrects a
  clock that was a few seconds off when some road was driven twice.

## [3.4.0] - 2026-12-29

A map of the signal over a floor plan. Nothing breaks calling code. Verified
live on the maintainer's Raspberry Pi and Mac — see
[docs/verified-on.md](docs/verified-on.md). Not run: the page in a browser on a
Linux desktop.

### Added
- **`wifi heatmap`** opens a page in the browser that maps the signal over a
  floor plan: load a picture of the plan, walk around with the computer, click
  where you stand, save the map as a PNG. macOS and Linux.
- **`WiFi::link()`**: signal, band and channel of the current connection
  without a scan, behind the new `Backend\SupportsLink`. On macOS it asks
  CoreWLAN, needs no Location Services and takes under 0.1 s. On Linux it
  needs `iw`.

## [3.3.1] - 2026-12-29

Fixes for joining a network, found by running 3.3.0 against a Raspberry Pi set
up the way Raspberry Pi Imager does it and against hidden and WPA3 networks.
Nothing breaks calling code; the behaviour changes are in
[UPGRADE.md](UPGRADE.md#33--331). Verified live on the maintainer's Raspberry
Pi — see [docs/verified-on.md](docs/verified-on.md). Not run: an Android phone.

### Fixed
- **`NmcliBackend::connect()` refused the right passphrase when a profile for
  the network was saved under another name.** Raspberry Pi Imager and
  cloud-init call theirs `netplan-wlan0-<SSID>`; the old profile was looked for
  by a name equal to the SSID, so `nmcli` found it, used its old key and
  ignored the passphrase it was given. After a password change on the router
  the device could not be joined to it again. Saved profiles are now found by
  their SSID.
- **A mistyped passphrase no longer costs the working profile on
  `NmcliBackend`.** The saved profile used to be deleted before the join. Now
  the join gets a profile of its own, and the saved one is deleted only once
  that has worked. `WpaCliBackend` already did it this way.
- **A mistyped passphrase no longer leaves a broken profile behind on
  `NmcliBackend`.** The profile `nmcli` made for the failed join stayed saved,
  and NetworkManager went on trying it.
- **`forget()` on `NmcliBackend` finds a network by its SSID**, whatever its
  profile is called. `wifi known` listed such a network and `wifi forget`
  answered "No saved network".
- **A wrong passphrase on `NmcliBackend` could come back as a plain
  `CommandFailed` ("exited with 3").** The sign it is read from,
  NetworkManager asking for the secret again, came 8 to more than 10 seconds
  in, and `nmcli` was given 10. It is given 15 now.
- **A locale set through `LC_ALL` broke the reasons for a failed join.** The
  commands ran with `LANG=C`, which `LC_ALL` overrides, so `nmcli` answered in
  the caller's language. They run with `LC_ALL=C` now.
- **`WpaCliBackend` could not join a hidden network.** A network the scan does
  not list now gets `scan_ssid 1`. When the scan table is still empty,
  `connect()` scans first.
- **`WpaCliBackend` showed WPA3 networks as WPA2.** WPA3-only and mixed
  WPA2/WPA3 networks are `WPA3`, as on `NmcliBackend`.

### Changed
- **`WpaCliBackend::connect()` says so when a network accepts WPA3 only.** It
  cannot join one and used to time out after 21 seconds without a reason. It
  now throws `UnsupportedOperation`, at once when the scan already lists the
  network.

## [3.3.0] - 2026-10-06

`wifi provision`, and what it stands on. Nothing in this release breaks
calling code; the behaviour changes are in
[UPGRADE.md](UPGRADE.md#32--33). Verified live on the maintainer's Raspberry
Pi on both Linux backends, with an iPhone on each — see
[docs/verified-on.md](docs/verified-on.md). Not run: an Android phone.

### Added
- **`wifi provision`**: one command that raises a setup hotspot, serves a
  page on it for a phone to pick a network and type its passphrase, and exits
  once the device has joined. The hotspot is a captive portal, so the phone
  opens the page by itself. The page answers before it joins — the phone
  loses it the moment the radio switches — and when a join fails the hotspot
  comes back and the page says why. Prints a QR code for the setup network
  when `qrencode` is installed, and names `<hostname>.local` when
  `avahi-daemon` is running.
- **`Provision\Portal`**: the reusable part — `networks()`, `connect()` and
  `status()` as methods and as framework-free JSON endpoints
  (`GET /api/networks`, `GET /api/status`, `POST /api/connect`) that any PHP
  application can mount behind its own authentication.
- **A failed join says why.** `WrongPassphrase` and `NoAddress` (both extend
  `CommandFailed`) on both Linux backends, and `NetworkNotFound` from
  `NmcliBackend::connect()`. On `WpaCliBackend` a wrong passphrase now also
  ends the wait as soon as `wpa_supplicant` has given up on the handshake,
  instead of after the full twenty-one seconds.
- **`HotspotConfig` takes a `channel`, a `country` and `captivePortal`.**
  `wifi hotspot start` has `--channel` and `--country`. `hostapd` gets
  `country_code` and announces it; until now the radio stayed in the world
  regulatory domain. `NmcliBackend` passes the channel on and refuses a
  country, which NetworkManager has no setting for.

### Security
- **An SSID or a passphrase could add commands to the script
  `WpaCliBackend::connect()` feeds to `wpa_cli`**, which usually runs as root.
  Both were written into that script as text, and `wpa_cli` reads it through
  a line editor: a line break starts a new command, and Ctrl-U wipes the one
  typed so far (measured on the Pi, where an SSID carrying Ctrl-U replaced the
  command with one of its own). This has been there since `WpaCliBackend` was
  added in 3.2.0 and matters to anyone who passes on an SSID or a passphrase
  they did not choose themselves — the provisioning demo does. The SSID now
  goes in as hex digits, and instead of the passphrase the 256-bit key WPA
  derives from it; nothing a caller supplies is written into the script.
- **`NmcliBackend::startHotspot()` no longer passes the hotspot passphrase as
  an argument.** `nmcli device wifi hotspot` has no other way to take it, so
  the hotspot is now a profile added without a passphrase and activated with
  `nmcli --ask`, which reads it from stdin. That was the last place a Linux
  backend put a passphrase in a process's arguments.

### Fixed
- **`WpaCliBackend::isHotspotActive()` said `active` for a hotspot that was
  off the air.** A `wpa_supplicant` that exits while `hostapd` serves the same
  interface puts the radio back into station mode; `hostapd` and `dnsmasq`
  live on. The check now also asks `iw` whether an interface is of type AP,
  and `startHotspot()` first kills daemons left over from such a hotspot.
- **A network name or a passphrase containing `"` or `\` could not be joined
  on `WpaCliBackend`.** Both were backslash-escaped, and `wpa_supplicant`
  does not read escapes there: it stored the backslashes as part of the
  value. Hex digits and a derived key need no quoting at all.
- **A passphrase that cannot be one** — not 8–63 printable ASCII characters —
  ended as an unexplained command failure on `WpaCliBackend`. It is now
  `WrongPassphrase`.
- `NmcliBackend::startHotspot()` leaves one `Hotspot` profile however often it
  is called, and none after a start that failed.
- `examples/provision`: a join right after the hotspot went down could fail
  with "no such network" — NetworkManager's list of networks is empty for a
  moment after the radio leaves access-point mode. The page now looks again.

## [3.2.5] - 2026-10-06

Hardening. No API changes; three behaviour changes are listed in
[UPGRADE.md](UPGRADE.md#32--325). Verified live on the maintainer's Raspberry
Pi — see [docs/verified-on.md](docs/verified-on.md).

### Security
- **Runtime files no longer live in `/tmp`.** `WpaCliBackend`'s `hostapd` and
  `dnsmasq` pid files and the watchdog's state file sat at fixed names in a
  world-writable directory and were written by root, so a local user could
  plant a symlink under one of those names and have root overwrite the file it
  pointed at. They, and the short-lived `hostapd` config, are now in
  `/run/php-wifi` (mode 0700; `WIFI_RUNTIME_DIR` overrides the path). A
  directory that is a symlink, belongs to another user or is writable by group
  or others is refused, for reading and deleting as well as for writing.
  `examples/watch/wifi-watch.service` declares it with `RuntimeDirectory=`.

### Fixed
- **A stopped hotspot's age no longer passes to the next one.** `wifi hotspot
  stop` left the watchdog's state file behind, so the watchdog could tear down
  a hotspot the provisioning demo had just raised, on the first tick nobody
  was attached. `wifi hotspot stop` and `start` now remove the file, a tick
  that finds no hotspot drops it, and a running watchdog whose file was
  removed starts the count again.
- **A stop followed at once by a start could lose the new pid file.**
  `hostapd` deletes its pid file as it exits, after the signal;
  `WpaCliBackend::stopHotspot()` now waits for it to exit.
- **`NmcliBackend` deleted profiles by name**, which matches every profile of
  that name whatever its type. `connect()` and `forget()` now delete only the
  Wi-Fi profile, by its UUID.
- **`wifi forget` on a network that is not saved** said it "was not found in
  the scan". It now says `No saved network named "…"`, on both Linux backends.
- **`WpaCliBackend::stopHotspot()` removed every address on the interface.**
  Called when no hotspot was up — the provisioning demo does that after a
  successful join — it threw away the DHCP lease. It now removes only the
  hotspot's own address.
- **The provisioning demo on `WpaCliBackend`**: `hotspot.sh` restarted the
  hotspot while the page was still joining, and the DHCP client the join had
  started was stopped together with the unit. The page now marks a running
  join (`PROVISION_JOINING`), and `provision.service` sets `KillMode=process`.

### Changed
- CI uses `actions/checkout@v5`.

### Verified
- The provisioning demo on `WpaCliBackend`, the last Linux item left under
  "Not verified" for 3.2.0. The run is where the three defects above it were
  found.

## [3.2.4] - 2026-09-16

No code changes.

### Changed
- Package description and keywords now name what the library does beyond
  scanning and joining: hotspot, watchdog, headless provisioning, and the two
  Linux backends. The README says it in its opening paragraph too.

## [3.2.3] - 2026-09-14

No code changes.

### Verified
- The watchdog's hotspot on the Pi, end to end with a real phone: it stays up
  past `--retry` while the phone is attached, and 24 seconds after the phone
  leaves, the hotspot is down and the device is back on its network. See
  [docs/verified-on.md](docs/verified-on.md).

## [3.2.2] - 2026-09-14

### Fixed
- **`WpaCliBackend::startHotspot()` refused to run when no `wpa_supplicant`
  was running.** Its first step, `wpa_cli disconnect`, fails at once in that
  case, and the failure aborted the start. With nothing holding the radio
  there is nothing to disconnect, so that failure is now ignored; a
  permission error still stops the start. Verified on the Pi.

### Verified
- A real phone attached to the watchdog's hotspot keeps it up past `--retry`
  — the one 3.2.0 scenario that had not been run on hardware. See
  [docs/verified-on.md](docs/verified-on.md).

## [3.2.1] - 2026-09-13

### Fixed
- `Parser\WpaCli\Printf::decode()` no longer passes a `\xNN` escape through
  `chr()`, whose PHP 8.5 signature accepts only a byte, so static analysis
  passes on PHP 8.5 again. Decoding is unchanged.

## [3.2.0] - 2026-09-13

A second Linux backend, the supervisor that raises it automatically, and a
further step of the passphrase-off-argv work 3.1 started: on both Linux
backends `connect()` now keeps it out of every process's arguments, while
`NmcliBackend::startHotspot()` and the macOS backend still pass it as one —
see the security notes in [README.md](README.md#security). Nothing in this
release changes calling code — see [UPGRADE.md](UPGRADE.md#31--32). Verified live on
the maintainer's Raspberry Pi — see
[docs/verified-on.md](docs/verified-on.md).

### Added
- **`WpaCliBackend`**: a full-parity Linux backend for machines with no
  NetworkManager (minimal Raspberry Pi OS Lite images, most embedded
  distributions) — scan, connect (including asking a DHCP client for an
  address once `wpa_supplicant` has associated), disconnect, known networks,
  forget, and a hotspot through `hostapd` + `dnsmasq`. It drives
  `wpa_supplicant` through `wpa_cli`. A passphrase is sent by running
  `wpa_cli -i <iface>` interactively with the script on the child's
  **stdin**, terminated by `quit`, so it never reaches argv; every other
  command is passed as arguments, because interactive `wpa_cli` waits forever when no
  `wpa_supplicant` is running. `connect()` without a passphrase joins the
  SSID's existing network block rather than adding an open one. With a
  passphrase it joins a new block first, and removes the SSID's older blocks
  and saves the config only once that block has associated — a mistyped
  passphrase leaves the working block in place. Other networks' blocks stay
  enabled. `forget()` removes every block for the SSID. A hotspot whose
  `dnsmasq` fails to start kills the `hostapd` it had already started and
  hands the interface back.
- **`BackendFactory::forLinux(CommandRunner $runner): Backend`**: probes
  `nmcli -t -f RUNNING general` (`LANG=C`) and returns `NmcliBackend` when it
  exits `0` and prints `running`, `WpaCliBackend` otherwise — a missing
  binary, a stopped NetworkManager, or any other failure. The probe never
  throws. `WiFi::create()` (via `forCurrentOs()`) now routes Linux through
  this probe; `forOs(Os::Linux, …)` is unchanged and always returns
  `NmcliBackend`.
- **`Command::$stdin` / `Command::$stdinIsSecret`**: a command can carry
  input written to the child's stdin (then the pipe is closed). `toDisplay()`
  renders it as `<<< '***'` when `$stdinIsSecret`, `<<< <stdin>` otherwise.
  `ShellCommandRunner` execs with an argv array
  (`proc_open($command->toArgv(), …)`) instead of a rendered shell string, so
  no `/bin/sh -c` (or, on Windows, a bare `cmd` wrapper) sits between this
  library and the tool it runs — except the deliberate `cmd /c "chcp 65001
  >nul & netsh …"` composite in `NetshBackend::scan()`, which keeps working
  unchanged because `cmd` is the program there, not a shell around one.
- **`Backend\Linux\ToolPath`**: resolves a tool's absolute path with `which`
  against a fixed search path that includes `/usr/local/sbin`, `/usr/sbin`
  and `/sbin` — directories absent from an unprivileged user's `PATH` on
  Debian and Raspberry Pi OS, where `proc_open()` resolves a bare program
  name using PHP's own `PATH`, never the `Command`'s own `$env`.
- **`Watchdog` (`Sanchescom\WiFi\Watchdog\Watchdog`) and CLI `wifi watch`**:
  keeps a headless device reachable. Raises a provisioning hotspot when the
  network is lost, counts attached stations (`iw dev <iface> station dump`)
  and leaves an occupied hotspot alone, and retries the real network once
  nobody is attached and `--retry` seconds have passed. `--once` runs a
  single check and prints the resulting state
  (`connected`/`recovered`/`hotspot_raised`/`hotspot_busy`/`failed`); the
  running loop logs a timestamped line to STDERR on every state change. The
  hotspot-raised timestamp survives a process restart via a small state file,
  and a clock that jumps behind it restarts the countdown instead of freezing
  it. A station count that cannot be read counts as occupied. Any exception in
  a tick is reported as `failed` without stopping the loop. A systemd unit
  ships in `examples/watch/`.
- **The provisioning demo remembers its last attempt.** `index.php` writes
  `{"at", "ssid", "ok", "error"}` to `PROVISION_STATE` (default
  `/run/php-wifi-provision/last-attempt.json`) after every submitted attempt
  and shows "Last attempt: … failed — <reason>" on the next `GET`; a record
  older than an hour, or timestamped in the future, is ignored. The
  passphrase is never part of it.

### Changed
- **`NmcliBackend::connect()`** now sends a supplied passphrase to `nmcli
  --ask` on its stdin instead of a plain argument, and deletes any existing
  connection profile for that SSID first. Measured on the Pi: `--ask` only
  prompts for a secret when `nmcli` has none of its own already, so a saved
  profile holding a stale passphrase made it connect with that stored secret
  and silently ignore a freshly typed, corrected one; deleting the profile
  first makes the new passphrase win, at the cost of any other setting that
  profile held (a static address, `autoconnect=no`).
- **`KnownNetwork` on `WpaCliBackend`** has no separate connection name to
  report: `$name` equals `$ssid`, and `$device` is always `null`.
  `$active` reflects `wpa_supplicant`'s `[CURRENT]` flag from
  `list_networks` — "selected", not necessarily "associated right now".

### Fixed
Seven defects `docs/verified-on.md`'s 3.2.0 runs found on real hardware — none
reproducible from fixtures:
1. **Every Linux tool was unreachable.** `wpa_cli`, `iw`, `dnsmasq` and DHCP
   clients live in `/usr/sbin`, absent from an unprivileged `PATH`, and 3.2
   had just removed the shell from the execution path — passing `PATH` in
   the command's own env does not help, since `proc_open()` resolves a bare
   name with PHP's own `PATH`. `WpaCliBackend` now resolves each tool's
   absolute path with `which` first (`Backend\Linux\ToolPath`).
2. **`nmcli --ask` ignored a freshly supplied passphrase** when a profile for
   that SSID already existed — see "Changed" above.
3. **A scan was read before it finished.** On a cold `wpa_supplicant`,
   `scan_results` was empty for several seconds, so every SSID looked absent
   and `connect()` failed with `NetworkNotFound`. `scan()` now polls up to 11
   times, 500ms apart, instead of reading once.
4. **Association was given microseconds.** The poll ran its fifteen attempts
   back to back with no pause, so `connect()` could never observe
   `wpa_state=COMPLETED` on real hardware. There is now a real interval
   between attempts (15 attempts, 1.5s apart).
5. **A hotspot could be raised but never stopped.** While the radio serves as
   an access point `iw dev` reports `type AP`, but device detection had been
   tightened to accept only `type managed`, so `hotspot stop` could not find
   the interface and the access point stayed up. `Parser\Iw\DevParser` now
   prefers a `managed` interface and falls back to any non-`P2P-device` one.
6. **Interactive `wpa_cli` waited forever with no `wpa_supplicant` running**,
   so `hotspot stop` on a hostapd-only box hung instead of failing.
   `WpaCliBackend` now passes every command as arguments, which fails at once,
   except the script that carries a passphrase.
7. **`connect` failed while a scan was already running.** With a saved network
   out of range, `wpa_supplicant` scans continuously and answers `scan` with
   `FAIL-BUSY`. `scan()` now reads that scan's results instead of failing.

Also fixed:
- `WpaCliBackend::scan()` never marked which scanned network the interface
  was actually joined to, so `list --connected` reported nothing even while
  connected. A separate `status` call now marks the matching row (by BSSID,
  falling back to SSID).
- Three tests assumed platform-specific behaviour that only broke once
  actually run on Linux, and would have failed CI on the first push: two
  assumed `BackendFactory::forCurrentOs()`/`WiFi::create()` always resolve to
  `NmcliBackend` on Linux, which is false wherever `forLinux()`'s probe finds
  no running NetworkManager — every Linux CI container measured so far; one
  assumed a probe of a nonexistent binary always leaves `stderr` empty,
  which is false where a failed `exec` is detected synchronously and the
  runner's own "Unable to start: …" message fills it instead.

## [3.1.0] - 2026-09-11

A small, additive release on top of 3.0.0. Nothing in this release changes
calling code — see [UPGRADE.md](UPGRADE.md#30--31).

### Added
- **`WiFi::connectTo(string $ssid, Credentials $credentials, ?Device $device = null)`**:
  joins a network without scanning first. `connect()` still scans, to resolve
  an SSID and to raise `NetworkNotFound` on a typo; `connectTo()` hands the
  SSID straight to the backend, for the case where the radio cannot scan
  because it is already running the provisioning hotspot.
- **`--password-file=<path>` / `--password-file=-`** for `connect` and
  `hotspot start`: reads the password from a file or from stdin, stripping
  exactly one trailing newline. Mutually exclusive with `--password`; an
  empty file, an empty value, a directory path, or a tty on stdin are each
  rejected with a clear message and exit `1`.
- **`wifi list --json`**: one JSON object per network (`ssid`, `hidden`,
  `bssid`, `channel`, `band`, `frequency`, `quality`, `dbm`, `security`,
  `securityFlags`, `connected`), pretty-printed to stdout. `--unique` and
  `--connected` apply first, as for the table; the hidden-SSID hint still
  goes to STDERR.
- **Cached scan for the provisioning demo**: `hotspot.sh` runs `wifi list
  --unique --json` before starting the hotspot and caches the result
  (`PROVISION_CACHE`); the demo page serves that cache instead of a live
  scan, which would otherwise see only the hotspot itself.
- **A self-stopping provisioning unit**: `index.php` writes a done marker
  (`PROVISION_DONE`) once a connection succeeds; `hotspot.sh` polls for it,
  for at most `PROVISION_TIMEOUT` seconds, then stops the web server and the
  hotspot and exits `0` (so `Restart=on-failure` does not bring it back).

### Changed
- **`KnownNetwork::$ssid`** now holds the real SSID, resolved with one extra
  `nmcli -g 802-11-wireless.ssid connection show <name>` call per profile;
  `$name` remains the connection name. A failed lookup falls back to the
  connection name rather than failing the whole list.
- **`NmcliBackend::knownNetworks()`** therefore costs N+1 `nmcli` commands
  for N wireless profiles, not one.
- The provisioning demo stops its own hotspot before joining and then uses the
  scanning `WiFi::connect()`. A single radio cannot serve an access point and
  join a network at the same time, and NetworkManager reports an empty scan
  list while it is an access point, so the radio has to be freed first.

### Fixed
- The provisioning demo could only ever see its own hotspot in the network
  list, because a single radio cannot scan while running an access point.
- The provisioning hotspot and web server outlived a successful setup —
  nothing stopped the unit once the device had joined the real network.
- `hotspot.sh` passed the hotspot password as a plain argv value on the
  `wifi` command line; it now pipes it through `--password-file=-` instead,
  which keeps it off `wifi`'s own argv. `nmcli` still receives it as an
  argument one process later, so it remains visible via `ps` on Linux for
  that instant; see [ROADMAP.md](ROADMAP.md) for closing that window too.
- macOS `connect()` reported success when `networksetup` had actually
  failed, because that tool exits 0 and only prints the reason (`Could not
  find network …` or `Failed to join network …`) on stdout; `connect()` now
  inspects that output and raises `NetworkNotFound` or `CommandFailed`.
- A mistyped passphrase used to end the provisioning session, because
  NetworkManager drops the access point to attempt the join and does not
  restore it.
- The provisioning page could not join a network while its own hotspot held
  the radio, because NetworkManager reports an empty scan list in AP mode;
  it now stops the hotspot first.

## [3.0.0] - 2026-09-10

A ground-up rewrite. See [UPGRADE.md](UPGRADE.md) for the full "2.x → 3.0"
mapping and [docs/verified-on.md](docs/verified-on.md) for what was run on
real hardware before this tag.

### Added
- **Object API**: `WiFi` is now a facade over one `Backend` — `WiFi::create()`
  auto-detects the OS; `new WiFi($backend)` injects one directly (tests use
  this with `FakeCommandRunner`). No more static mutable state.
- **Value objects**: `Network` (readonly, replaces `AbstractNetwork`),
  `NetworkCollection` (replaces the old `Collection`), `Signal` (`dbm` +
  `quality`, replaces `to_dbm()`/`to_quality()`), `Bssid`, `Device`,
  `Credentials`, `KnownNetwork`, `Hotspot`, `HotspotConfig`.
- **Enums**: `Band` (`GHz2_4`/`GHz5`/`GHz6`) and `Security`
  (`WPA3`/`WPA2`/`WPA`/`WEP`/`Open`/`Unknown`) replace string constants.
- **Known networks**: `WiFi::knownNetworks(): list<KnownNetwork>` and
  `WiFi::forget(KnownNetwork|string)`, backed by `nmcli connection show` on
  Linux (`SupportsKnownNetworks`); not supported on macOS or Windows.
- **Hotspot**: `WiFi::startHotspot(HotspotConfig)`, `stopHotspot()`,
  `isHotspotActive()` via `nmcli device wifi hotspot` on Linux
  (`SupportsHotspot`); not supported on macOS or Windows.
- **`PermissionDenied`** exception, a `CommandFailed` subclass raised when
  the underlying tool reports "Not authorized" / "Insufficient privileges";
  the CLI maps it to exit code `3` and prints an OS-tailored hint (the
  polkit pointer on Linux, "run with sufficient privileges" elsewhere).
- **CLI**: `device`, `known`, `forget <ssid-or-name>` and
  `hotspot {start|stop|status}` commands, on top of the existing
  `list`/`connect`/`disconnect`. Exit codes: `0` success, `1` general
  error/usage, `2` unsupported operation (capability not implemented by
  this backend), `3` permission denied.
- **Provisioning demo** (`examples/provision/`): a headless Raspberry Pi
  setup wizard — a temporary hotspot plus a small PHP page a phone can use
  to scan and join the real network, no SSH or monitor required.
- **`docs/verified-on.md`**: the raw output of every CLI command run live
  on a Raspberry Pi (NetworkManager 1.52.1), including one real `connect`
  — the release gate for this tag.
- CLI capability interfaces (`Backend`, `SupportsKnownNetworks`,
  `SupportsHotspot`) let `WiFi::supports(string $capabilityInterface)`
  check what the active backend can do before calling it.

### Changed (Breaking)
Every item in the [UPGRADE.md "2.x → 3.0"](UPGRADE.md#2x--30) table,
including:
- `WiFi::` static helpers, `Collection` filter/sort methods,
  `AbstractNetwork` properties and `$network->connect()`/`disconnect()`
  are all replaced — see UPGRADE.md for the one-to-one mapping.
- **`null` instead of sentinels.** A network with no signal reading is
  `$network->signal === null` (was `-100` dBm / `0%`); an unrecognised
  channel is `$network->channel === null` / `$network->band === null`
  (was `frequency === 0`).
- **macOS `disconnect()` no longer removes the preferred network** — it
  only power-cycles the radio (`-setairportpower off` then `on`), matching
  what "disconnect" means on the other two platforms.
- `Sanchescom\WiFi\Shell\Os::current()` throws `UnsupportedOperation` (not
  a bespoke `UnknownSystemException`) when `PHP_OS_FAMILY` is not `Linux`,
  `Darwin` or `Windows`.

### Removed
- The seven global helper functions autoloaded into every consumer's
  namespace: `to_dbm()`, `to_quality()`, `to_hex()`, `trim_first()`,
  `extract_bssid()`, `extract_after()`, `glue_commands()`.
- `WiFi::setCommandClass()` / `WiFi::setPhpOperationSystem()` and all other
  process-global static state.
- `AbstractNetwork` and the per-OS positional-array parsing it was built
  on (`$network[2]` meaning different things on different platforms).
  Replaced by pure parsers (`src/Parser/**`) that build `Network` directly.
- The `Sanchescom\WiFi\Exceptions\*` namespace (`CommandException`,
  `NetworkNotFoundException`, `DeviceNotFoundException`,
  `UnknownSystemException`) — replaced by `Sanchescom\WiFi\Exception\*`.
- `Sanchescom\WiFi\System\Windows\Profile` — replaced by
  `Sanchescom\WiFi\Backend\Windows\ProfileFile`.

### Fixed
- **Linux:** an nmcli SSID ending in a backslash (`\` is `nmcli --terse`'s
  own escape character) was silently dropped instead of parsed.
- **Windows:** a `netsh` scan block with more than one BSSID for the same
  SSID could misalign every network parsed after it; blocks are now
  scanned per field instead of by a fixed row count.
- 2.4 GHz channel 14 now reports its correct centre frequency, 2484 MHz
  (was 2477 MHz).
- The CLI's hidden-SSID hint is OS-aware: it names macOS Location Services
  only when the active backend is `NetworksetupBackend`; on every other
  backend it reports how many networks broadcast no SSID at all.
- `forget` prints `Forgot <name>.` on success instead of nothing.
- `PermissionDenied`'s hint is tailored per OS (the polkit pointer on
  Linux; "run the command with sufficient privileges" elsewhere) instead
  of a single generic message.
- **Windows:** `ProfileFile` now renders its template in a single
  `strtr()` pass instead of parallel `str_replace()` arrays, so an SSID
  equal to a template placeholder (e.g. `{key}`) can no longer make the
  rendered profile contain the passphrase in place of the network name.
- **Windows:** a `netsh` scan block's `Band :` field (present on Windows 11
  22H2+) is now honoured when parsing networks, so a 6 GHz access point is
  reported as `Band::GHz6` with the correct frequency instead of being
  misclassified as 5 GHz from its channel number alone.

## [2.1.0] - 2026-09-09

### Added
- `connect()` and `disconnect()` accept `null` for `$device` and detect the wireless device (`nmcli -t -f DEVICE,TYPE device`, `networksetup -listallhardwareports`, `netsh wlan show interfaces`); `DeviceNotFoundException` when there is none. CLI `--device` is optional.
- `Collection::get6GhzNetworks()` / `WiFi::get6GhzNetworks()`; 6 GHz frequencies (5950 + 5 × channel) when macOS reports the band.
- `Collection::uniqueBySsid()` — strongest radio per SSID, hidden networks kept; CLI `list --unique`.
- `AbstractNetwork::$ssidRedacted` and `Collection::hasRedactedSsids()`; the CLI warns on STDERR when macOS hid the names.
- README: polkit rules for running `connect()` as `www-data` on Linux.
- CI: a `--prefer-lowest` job.

### Changed
- **Every shell argument is escaped** (`escapeshellarg()` on Linux/macOS; on Windows `"`, `%`, `!` are replaced with a space). SSIDs with spaces now work on macOS; the exact command strings changed, so tests that asserted them must be updated.
- **Windows profile** is written to a random file under `sys_get_temp_dir()` (was `vendor/…/tmp/<ssid>.xml`), with the SSID and passphrase XML-escaped, and deleted in a `finally`. The package's `tmp/` directory is gone.
- Band filters (`get24GhzNetworks()`, `get5GhzNetworks()`) select by frequency instead of channel number; a network whose channel is unknown (`frequency === 0`) is in no band.
- Coding standard PSR-12 (was PSR-2); PHPStan level 6 with no baseline.
- `Windows\Network::getProfileService()` now declares its return type as `: Profile`, and `Windows\Profile::$ssid` / `$securityType` are now typed `string`; see UPGRADE.md if you subclass either.
- Dev dependencies: `phpunit/phpunit` ^11.5 (was ^11.0), `phpstan/phpstan` ^2.2 (was ^2.0) — the first versions clean at PHPStan level 6 / PHPUnit 11 config.
- `Windows\Profile::create()` throws `InvalidArgumentException` for a security type outside `WPA3`/`WPA2`/`WPA`/`WEP`/`Unknown` (the library itself only ever passes one of those).

### Fixed
- Linux: an SSID containing `:` shifted every field after it (`nmcli --terse` escapes it as `\:`).
- Windows: an SSID or passphrase that is not valid UTF-8 rendered an empty XML element in the profile; it now renders U+FFFD for the invalid bytes.
- Windows: a value ending in an odd number of backslashes could swallow the closing quote of a `netsh` argument; the run is now doubled.

## [2.0.1] - 2026-09-08

### Changed
- **License:** MIT (was GPL-3.0). All code is by the copyright holder.
- `php` constraint is now `^8.2` — 8.4 and 8.5 install; 8.1 could never resolve 2.0.0 because `illuminate/collections` 11 already required 8.2.
- `illuminate/collections` constraint is now `^11.0 || ^12.0 || ^13.0`, so the package coexists with Laravel 11, 12 and 13 applications.
- `getSecurityType()` recognises `WPA3` (new constant `AbstractNetwork::WPA3_SECURITY`) and returns `Unknown` instead of `WEP` when nothing matches.
- Composer scripts renamed: `check-style` → `lint`, `fix-style` → `fix`; new `analyse` (PHPStan).

### Fixed
- **Linux:** `nmcli` reports signal as a percentage; it was stored as dBm and quality was derived from it (`+95 dBm`, `390 %`). Both fields are now correct.
- **macOS:** the dBm reading from `system_profiler` (and from the legacy `airport` table) was converted as if it were a percentage (`-59 dBm` became `-129.5 dBm`).
- **macOS:** every network was reported `connected: true` when SSIDs are redacted; only the current network is now, and never when its name is `<redacted>`.
- **macOS:** the `awdl0` interface block was parsed as extra networks; only the first Wi-Fi interface (`Card Type:`) is scanned.
- **macOS:** networks for which `system_profiler` reports no `Signal / Noise` line were reported as `0 dBm` / `100 %` — the strongest possible reading — and so won `getStrongest()`; they now report `-100 dBm` / `0 %`.
- **Windows:** `WPA3-Personal` networks selected the WPA (TKIP) profile template; a `WPA3.xml` (WPA3SAE) template is added.
- Test suite: PHPUnit 11 configuration and attributes (12 deprecations removed); `failOnWarning`/`failOnNotice`/`failOnDeprecation` enforced.

### Added
- GitHub Actions CI: PHP 8.2–8.5 × `illuminate/collections` 11/12/13 (Travis configuration removed).
- `.gitattributes` so `composer require` no longer ships tests and tooling.
- Real `system_profiler` fixtures (macOS 26.5), redacted and named, covering the parser 2.0.0 introduced.

## [2.0.0] - 2025-11-15

### Breaking Changes
- **Minimum PHP version is now 8.1** (previously 7.2.8)
- Replaced `tightenco/collect` with `illuminate/collections`
- All methods now have strict return type declarations
- Properties are now strictly typed

### Added
- **New Collection Methods:**
  - `getBySecurity(string $type)` - Filter networks by security type
  - `getByMinSignalStrength(float $dbm)` - Filter by minimum signal strength
  - `getByChannel(int $channel)` - Filter networks by specific channel
  - `get24GhzNetworks()` - Get networks on 2.4GHz band
  - `get5GhzNetworks()` - Get networks on 5GHz band
  - `sortBySignalStrength()` - Sort networks by signal strength
  - `getStrongest()` - Get the strongest available network

- **New WiFi Static Methods:**
  - `WiFi::getConnected()` - Quick access to connected networks
  - `WiFi::getStrongestNetwork()` - Get strongest network directly
  - `WiFi::get24GhzNetworks()` - Get 2.4GHz networks directly
  - `WiFi::get5GhzNetworks()` - Get 5GHz networks directly
  - `WiFi::getNetworksBySecurity(string $type)` - Filter by security type

### Changed
- **Complete refactoring with PHP 8.1+ features:**
  - Added typed properties throughout the codebase
  - Replaced `list()` with array destructuring syntax `[]`
  - Added strict types declaration to all files
  - Improved type safety with union types where appropriate
  - Modern array and string syntax

- **Updated Dependencies:**
  - `php`: ^8.1 || ^8.2 || ^8.3 (was ^7.2.8)
  - `illuminate/collections`: ^11.46 (replaces tightenco/collect ^5.8)
  - `splitbrain/php-cli`: ^1.3 (was ^1.1)
  - `phpunit/phpunit`: ^11.0 (was ^8.0)
  - `mockery/mockery`: ^1.6 (was ^1.2)
  - `squizlabs/php_codesniffer`: ^3.8 (was ^3.4)
  - `phpstan/phpstan`: ^1.10 (was ^0.11.5)
  - `phplucidframe/console-table`: ^1.3 (was ^1.2)

### Improved
- Enhanced README.md with:
  - Comprehensive API documentation
  - More usage examples
  - Platform-specific notes
  - Migration guide from v1.x
  - Feature highlights
  - Detailed method references with tables

### Fixed
- Type safety issues with float properties
- Command execution error handling
- Collection method signatures compatibility
- `getFrequency()` now returns 0 instead of null for unknown channels (fixes TypeError on macOS)
- macOS: Migrated to `system_profiler SPAirPortDataType` (official Apple tool) for WiFi scanning
- macOS: Maintained backward compatibility with old `airport` format for legacy systems
- macOS: No more deprecation warnings

## [1.x] - Previous Versions

Legacy version with PHP 7.2+ support.
