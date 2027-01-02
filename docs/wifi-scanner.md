---
title: Wi-Fi scanner and channel finder for Linux, macOS and Windows
description: A free, open-source Wi-Fi scanner that runs from the command line. See the networks around you, which channels are busy and which one to set on your router.
image: /images/wifi-scanner.png
---

# Wi-Fi scanner and channel finder for Linux, macOS and Windows

`wifi scanner` lists the Wi-Fi networks around you and tells you which channel
is the least busy, so you can set it on your router. It opens a page in your
browser and keeps scanning. It is free and open source.

![Wi-Fi scanner page: channel 11 is freer than channel 1 on 2.4 GHz, channels 36 to 48 are the best on 5 GHz, and a table of nine networks](images/wifi-scanner.png)

The names in this picture are made up. The page is the real one.

## Run it

You need PHP 8.2 or newer and Composer.

```
composer require sanchescom/php-wifi
vendor/bin/wifi scanner
```

On Linux with NetworkManager, run it with `sudo` if you are not at the desktop,
for example over SSH. Without that NetworkManager does not start a new scan, and
the page warns you that the list may be old.

To see one scan in the terminal, add `--once`. This is a Raspberry Pi at my home:

```
$ wifi scanner --once
2.4 GHz
  1        #####                1 other network
  6                             no other networks
  11       #####                1 other network
  Channel 6 is the least busy.

5 GHz
  36–48                         no other networks
  149–161  #########            2 other networks
  Channels 36–48 are the least busy.
```

## How it picks a channel

On 2.4 GHz only channels 1, 6 and 11 do not overlap, so it picks one of those.
A network on channel 3 disturbs both 1 and 6, and counts for both.

On 5 GHz routers usually take four channels at once. The scanner compares 36–48
with 149–161. It shows the channels between them but does not recommend them,
because a router there has to move away when it hears radar. Not every country
allows 149–161, so your router may not offer them.

A strong network counts for more than a weak one. Your own network does not
count, and neither does its other band. If the best channel is only a little
better than yours, the advice is to stay.

The page goes by the strongest of the last three readings of a network. One scan
alone can be far off: my Raspberry Pi sometimes reports a strong access point 30
to 40 dB too weak. `--once` has only one scan to go by, and so has the page on
macOS, which does not say which access point is which.

## What it does not know

- How much traffic a network carries. A quiet network with a strong signal
  looks as bad as a busy one.
- How wide the channels are. It assumes 20 MHz on 2.4 GHz and 80 MHz on 5 GHz.
- What to do on 6 GHz. Such networks are in the table, without advice.

## Differences between systems

| | Names | Time for a new scan |
| --- | --- | --- |
| Linux, NetworkManager | yes | about 3 seconds |
| Windows 10 | yes | about 5 seconds |
| macOS | hidden by the system | about 9 seconds |

macOS shows the channels but not the names, unless the program that runs PHP may
use Location Services. Other radios of your own router then look like
neighbours, and the advice may be wrong. The page says so.

On Windows it reads the output of `netsh` in English. I expect it to fail on a
Windows in another language, and I have not tried Windows 11.

The page answers only your own computer, and nothing is sent anywhere.

## Other scanners

[LinSSID](https://sourceforge.net/projects/linssid/) is a graphical scanner for
Linux. If you want to know how strong the signal is in each room, make a
[Wi-Fi heatmap](wifi-heatmap.md) instead.

I maintain PHP WiFi. The code is
[on GitHub](https://github.com/sanchescom/php-wifi) under the MIT licence.
