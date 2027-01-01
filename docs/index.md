---
title: PHP library and CLI for Wi-Fi
description: Scan and join Wi-Fi networks from PHP, find the least busy channel, map the signal over a floor plan, run a hotspot and keep a headless Raspberry Pi online.
---

# PHP library and CLI for Wi-Fi

PHP WiFi scans and joins Wi-Fi networks from PHP code or from the command line.
It drives `nmcli` or `wpa_cli` on Linux, `networksetup` on macOS and `netsh` on
Windows.

```
composer require sanchescom/php-wifi
```

- [Wi-Fi scanner and channel finder](wifi-scanner.md)
- [Make a Wi-Fi heatmap of your home from the command line](wifi-heatmap.md)
- [Wardriving with a Raspberry Pi and a phone](wardriving-raspberry-pi.md)
- [How to connect to Wi-Fi with nmcli, and what its errors mean](connect-to-wifi-nmcli.md)
- [Set up Wi-Fi on a Raspberry Pi without a monitor or keyboard](raspberry-pi-wifi-setup-headless.md)
- [Can a Raspberry Pi detect motion from Wi-Fi signal strength?](wifi-motion-detection-rssi.md)
- [What was run on real hardware before each release](verified-on.md)
- [Source code and full documentation on GitHub](https://github.com/sanchescom/php-wifi)
