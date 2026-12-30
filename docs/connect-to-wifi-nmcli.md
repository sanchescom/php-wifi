---
title: How to connect to Wi-Fi with nmcli, and what its errors mean
description: Connect to Wi-Fi from the Linux command line with nmcli without leaving the password in your shell history, and fix the errors I met on a real Raspberry Pi.
---

# How to connect to Wi-Fi with nmcli, and what its errors mean

`nmcli` is the command-line tool of NetworkManager. Raspberry Pi OS has used
NetworkManager by default since Bookworm, and so do many desktop Linux systems.

```
nmcli device wifi list
sudo nmcli --ask device wifi connect "Home"
```

The first command lists the networks. The second joins the network `Home` and
asks for the password. NetworkManager saves the network and joins it again
after a restart.

You will often see the password given in the command itself:

```
sudo nmcli device wifi connect "Home" password "my password"
```

That works too, but your shell keeps the password in its history, and other
users of the machine can read it in `ps` while the command runs.

## Useful commands

| Task | Command |
| --- | --- |
| Scan again before listing | `nmcli device wifi list --rescan yes` |
| See what you are connected to | `nmcli device status` |
| List saved networks | `nmcli connection show` |
| Use a certain Wi-Fi adapter | `sudo nmcli --ask device wifi connect "Home" ifname wlan0` |
| Join a hidden network (I have not tried this on a real one) | `sudo nmcli --ask device wifi connect "Home" hidden yes` |
| Disconnect | `sudo nmcli device disconnect wlan0` |
| Forget a network | `sudo nmcli connection delete "Home"` |
| Turn the radio on | `sudo nmcli radio wifi on` |

## The errors

I maintain a PHP library that runs `nmcli`, so I provoke these errors on a
Raspberry Pi and write down what it says.

### "Passwords or encryption keys are required to access the wireless network"

If you see this after you typed a password, the network refused it and
NetworkManager is asking again. On my Pi the message took about 9 seconds
to come. With a short timeout, such as `nmcli -w 10`, you may get only
`Error: Timeout 10 sec expired.` and never learn the reason. I use 15 seconds.

### The password is right and it still fails

Look for an old saved profile of the same network:

```
nmcli connection show
```

Raspberry Pi Imager and cloud-init save the network under a name such as
`netplan-wlan0-Home`. When the router's password changes, `nmcli device wifi
connect` finds that old profile, uses its old password and ignores the one you
typed. Delete the profile and connect again:

```
sudo nmcli connection delete "netplan-wlan0-Home"
sudo nmcli --ask device wifi connect "Home"
```

When I tried this with the old profile in place, the right password failed after
14 seconds. Without the profile the Pi joined in one second. If you are
connected over that same Wi-Fi, for example by SSH, deleting the profile cuts
you off. Use a cable or a keyboard.

### "No network with SSID 'Home' found"

`nmcli` does not see the network. Check the spelling, capital letters included,
and scan again with `--rescan yes`. Right after the radio has been an access
point, the list is empty for a moment, so wait and try once more.

On a new Raspberry Pi the radio stays off until the Wi-Fi country is set. Run
`sudo raspi-config` and choose it under the localisation options.

### "Not authorized to control networking"

Your user may not change the network. Use `sudo`. A web server or a cron job
needs a polkit rule; there is
[one you can copy](https://github.com/sanchescom/php-wifi#linux--privileges-polkit)
in the README of my library.

### Exit codes for scripts

| Code | Meaning |
| --- | --- |
| 0 | Success |
| 3 | The timeout ran out. A wrong password often ends here. |
| 4 | The connection could not be activated |
| 8 | NetworkManager is not running |
| 10 | The network, device or profile does not exist |

Set `LC_ALL=C` if your script reads the messages. `LANG=C` is not enough: a
system with `LC_ALL` set still answered me in Russian.

## The same from PHP

[PHP WiFi](https://github.com/sanchescom/php-wifi) runs these commands for you.
It passes the password through standard input, finds the old profile by network
name and says why a join failed.

```
composer require sanchescom/php-wifi
printf '%s' "$PASSWORD" | sudo vendor/bin/wifi connect --ssid=Home --password-file=-
```

With a wrong password it answers `The passphrase for "Home" was not accepted.`
and keeps the saved profile that worked.

If the device has no keyboard or screen at all, see
[how to set up Wi-Fi on a Raspberry Pi from a phone](raspberry-pi-wifi-setup-headless.md).

Sources: my [records of live runs](verified-on.md) and the
[nmcli manual](https://networkmanager.dev/docs/api/latest/nmcli.html).
