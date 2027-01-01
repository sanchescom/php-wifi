---
title: Wardriving with a Raspberry Pi and a phone
description: Record Wi-Fi networks from a car with a Raspberry Pi, take the route from a GPX app on your phone, and get a map. No GPS receiver needed. Free and open source.
image: /images/wardriving-map.png
---

# Wardriving with a Raspberry Pi and a phone

Wardriving is driving around while a computer notes which Wi-Fi networks it
hears and where. The place usually comes from a GPS receiver. Here it comes
from your phone, which records the route while a Raspberry Pi listens.
`wifi wardrive` puts the two together on a map afterwards.

![Map of a shopping area with blue dots for secured and orange dots for open Wi-Fi networks along the streets](images/wardriving-map.png)

This is a part of my first drive, around a shopping centre. On about 60 km of
road the Pi heard 4357 access points, and 2703 of them are on the map. The rest
were heard while the route was switched off on my phone.

## What you need

- A Raspberry Pi with Wi-Fi, or another Linux computer, with `iw`, PHP 8.2 or
  newer and Composer
- A power bank and a good cable. My first cable was too weak, and the Pi
  reported low voltage until I changed it.
- A phone with an app that records a route and exports it as GPX with times. I
  used Open GPX Tracker on an iPhone.

## Record

Let the Pi join the phone's hotspot before you leave. It has no clock that runs
without power, so it needs the internet to know the time. Then, on the Pi:

```
composer require sanchescom/php-wifi
sudo vendor/bin/wifi wardrive record scans.jsonl
```

Start the route in the phone app and drive. On the phone, open
`http://<address of the Pi>:8080/` to see the number of access points, the
newest ones, and whether the Pi gets enough power.

Leave the route running when you stop for a while. What the Pi hears without a
route has no place on the map. I switched it off in a car park, forgot about it,
and lost the road to the next shop.

If the phone loses the Pi or the internet, the recording goes on. Every scan is
added to the file at once, so a power cut costs a few seconds.

To start recording whenever the Pi gets power, use the
[systemd unit in the README](https://github.com/sanchescom/php-wifi#wifi-wardrive).

## Make the map

Copy `scans.jsonl` and the GPX file to any computer with PHP and run:

```
vendor/bin/wifi wardrive map scans.jsonl route.gpx --streets
```

You get `wardrive.html`, a single file that opens in a browser. You can zoom,
search for a name, and hide the open or the secured networks.

`--streets` draws the streets under the dots. It downloads them from
OpenStreetMap, whose server then sees the rough area you drove in. Without the
option nothing leaves your computer.

## How exact it is

A dot is the spot on the road where the network was heard best. The router is
somewhere near it. The shops I checked were 20 to 110 m from their address on
OpenStreetMap.

If the Pi's clock is a little off, all dots slide along the road. When you drive
a road twice, the command compares the two passes and works the error out.
On my drive the passes agreed to within 28 m after a correction of one second.
If no road was driven twice, you can set the correction with `--shift`.

Phones and cars carry hotspots too. The command puts them in a group of their
own, by their name or because it heard them in places far apart.

## Before you share the map

The route probably starts and ends at your home. This leaves out everything
within 500 m of both ends, and all the phones and cars:

```
vendor/bin/wifi wardrive map scans.jsonl route.gpx --hide-home=500
```

Places where you stopped on the way stay on the map.

`--wigle=networks.csv` also writes a file in the format of
[wigle.net](https://wigle.net/), a public map of wireless networks. Networks with
`_nomap` in the name are left out of this file. Nothing is uploaded until you ask
for it:

```
vendor/bin/wifi wardrive upload networks.csv --token-file=wigle-token
```

You need a WiGLE account. The file `wigle-token` holds one line, the API name and
the API token from [your account page](https://wigle.net/account) with a colon
between them. Use `--hide-home` when you make the CSV file, because this command
cannot take an upload back.

The Pi only notes the names and settings that access points announce. It does
not join them or record anyone's traffic. The law on this differs between
countries, so check yours.

## Limits

- Recording works on Linux only. The map can be made on macOS too.
- I made this drive with an early script of mine, and turned it into the command
  afterwards. The command itself has run on the Pi at home, not yet in a car.
- One Raspberry Pi 4 with its built-in antenna is all I have tried.
- A USB GPS receiver is not supported.

If you want a tool that also takes a GPS receiver and captures packets, look at
[Kismet](https://www.kismetwireless.net/). On Android there is the
[WiGLE app](https://wigle.net/), which needs only the phone.

I maintain PHP WiFi. The code is
[on GitHub](https://github.com/sanchescom/php-wifi) under the MIT licence.
