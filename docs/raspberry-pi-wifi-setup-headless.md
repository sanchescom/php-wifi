---
title: Set up Wi-Fi on a Raspberry Pi without a monitor or keyboard
description: Get a headless Raspberry Pi onto Wi-Fi with Raspberry Pi Imager, with a network cable, or from your phone through a setup page on the Pi's own hotspot.
---

# Set up Wi-Fi on a Raspberry Pi without a monitor or keyboard

Which way is best depends on where the Pi is now.

- If you are about to write the SD card, enter the network in Raspberry Pi Imager.
- If the Pi is next to your router, plug in a cable and use SSH.
- If the Pi will move to a place whose Wi-Fi you don't know, let it open its own
  hotspot and set it up from a phone.

## 1. Raspberry Pi Imager

Before Imager writes the card, it offers to customise the system. Enter the
Wi-Fi network and its password there, and turn on SSH under remote access so
that you can log in later. The Pi joins on its first start.

This works for a network you know today. If the password changes, the Pi stays
offline until someone reaches it another way.

## 2. A cable and SSH

Connect the Pi to the router with a network cable, log in and run:

```
sudo nmcli --ask device wifi connect "Home"
```

If the right password is refused, an old profile is the likely reason. See
[what nmcli errors mean](connect-to-wifi-nmcli.md).

## 3. A setup page on your phone

`wifi provision` is a command from my library,
[PHP WiFi](https://github.com/sanchescom/php-wifi). It has to be installed on
the Pi beforehand, while the Pi still has a connection. It needs PHP 8.2 or
newer, Composer and root:

```
composer require sanchescom/php-wifi
sudo vendor/bin/wifi provision
```

It prints the name and password of the setup network:

```
Setup network: <hostname>-setup
Passphrase:    <twelve random characters>
Setup page:    http://10.42.0.1/
```

Then, on the phone:

1. Join the setup network. The page opens by itself, as in a hotel. If it does
   not, open `http://10.42.0.1/`.
2. Pick the home network and type its password.
3. The hotspot disappears and the Pi joins. If the password was wrong, the
   hotspot comes back and the page says so.

In my test on a Raspberry Pi 4 the Pi was on the home network 8 seconds after I
sent the right password from an iPhone. The hotspot closes after 15 minutes if
nobody finishes the setup.

To choose the name and password yourself, for example to print them on the box:

```
sudo vendor/bin/wifi provision --ssid=my-device --password-file=/etc/wifi-setup.pass
```

The Pi has one Wi-Fi radio, and it cannot be a hotspot and join a network at
once. So if you start the command over SSH on Wi-Fi, you lose that SSH session.

## Keep it online afterwards

`wifi watch` checks the connection and joins again when it drops. If it can't,
it raises a hotspot so that somebody can reach the Pi, and later tries the home
network again. A
[systemd unit](https://github.com/sanchescom/php-wifi/tree/master/examples/watch)
is in the repository.

## Limits

- I tested the setup page with an iPhone. I have not tried an Android phone.
- I ran `wifi provision` on one Raspberry Pi 4 with Debian 13, no other board.
- The repository has no systemd unit that starts `wifi provision` at boot, so
  you have to write your own.

If you don't want PHP on the device, look at
[comitup](https://github.com/davesteele/comitup) or
[wifi-connect](https://github.com/balena-os/wifi-connect). Both also set up
Wi-Fi through a hotspot.
