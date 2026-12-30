---
title: Can a Raspberry Pi detect motion from Wi-Fi signal strength?
description: I tested Wi-Fi motion detection on a Raspberry Pi 4 with plain RSSI and no CSI. Two runs in one evening gave two different answers. The numbers and the method.
image: /images/wifi-motion-chart.png
---

# Can a Raspberry Pi detect motion from Wi-Fi signal strength?

Not reliably, in my test. I ran it twice in one evening on a Raspberry Pi 4,
using only the strength of the Wi-Fi signal (RSSI). Walking showed up in the
second run and not in the first.

Many Wi-Fi sensing projects read channel state information (CSI). The chip in
the Pi 4 gives that out only with patched firmware, for example
[nexmon_csi](https://github.com/seemoo-lab/nexmon_csi). I wanted to see how far
plain signal strength would get me.

## How I tested it

The Pi was in one room, the router was in the next, and I was in between. A
voice told me to walk or freeze, in random order, 12 seconds at a time. The Pi
read its signal from `/proc/net/wireless` about 19 times a second, on 5 GHz.

A script measured how much the signal varied. It chose its threshold on the
first half of each run and was tested on the second half. I set the pass mark
before I started: 7 of 8 blocks right.

## Results

![Bar chart of the signal spread in each 12-second block of both runs](images/wifi-motion-chart.png)

| | Run 1 | Run 2 |
| --- | --- | --- |
| Blocks recorded | 10 of 16 | 16 of 16 |
| Spread while walking | 0.81 dB | 0.80 dB |
| Spread while standing still | 0.80 dB | 0.50 dB |
| Test blocks right | 1 of 5 | 5 of 8 |

The spread is the median standard deviation over 4-second windows. The chart
uses the last 9 seconds of each block, so its bars differ a little from the table.

Run 1 is short because the Pi has no battery-backed clock. Its time jumped by
112 seconds in the middle of the run and the recording stopped early.

Both runs missed the pass mark. Later I tried a longer window, and it got 15 of
16 blocks right on run 2. On run 1 it got 5 of 10, no better than tossing a
coin. I picked that window after seeing the data, so I don't count it.

## What I don't know

- Before run 2 I slowed the Pi's processor to 600 MHz, because my power supply
  was too weak. I don't know if that mattered.
- I did not try 2.4 GHz, other rooms or a router in the same room.
- Two short runs in one house say little about yours.

If you try this, read the clock with `hrtime()` or another monotonic timer, or a
time correction will spoil the recording as it did mine.

Motion detection is not going into my library,
[PHP WiFi](https://github.com/sanchescom/php-wifi). It does show signal strength,
and it can [draw a Wi-Fi heatmap of your home](wifi-heatmap.md).
