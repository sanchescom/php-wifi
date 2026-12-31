---
title: Make a Wi-Fi heatmap of your home from the command line
description: A free, open-source Wi-Fi heatmap tool for macOS and Linux. Load a floor plan, walk around with a laptop, click where you stand and save the map as a PNG.
image: /images/wifi-heatmap.png
---

# Make a Wi-Fi heatmap of your home from the command line

`wifi heatmap` shows where the Wi-Fi in a house or an office is weak. You walk
around with a laptop, click your place on the floor plan, and the page colours
the plan by signal strength. It is free, open source and runs on macOS and Linux.

![Wi-Fi heatmap of two floors: strong signal in the basement room with the router, weak in the far corner upstairs](images/wifi-heatmap.png)

This is my house. The router is in the basement, where I measured -42 dBm in
the same room. In the far corner upstairs it was -83 dBm.

## What you need

- A laptop with macOS or Linux, connected to the network you want to map
- PHP 8.2 or newer and Composer
- On Linux, the `iw` program
- A picture of the floor plan. Without one you can click on an empty grid.

## How to make the map

```
composer require sanchescom/php-wifi
vendor/bin/wifi heatmap
```

1. The page opens in your browser. Press `Load floor plan` and pick the picture.
2. Stand somewhere, hold still and click that place on the plan. Each click
   takes five readings within about a second and averages them.
3. Walk on and repeat. Corners and the rooms farthest from the router matter most.
4. Press `Save PNG`.

For a second floor, save the map, press `Clear` and load the next plan.

## How to read it

The numbers are in dBm and always negative. Closer to zero is stronger, so -42
is a much better signal than -83. The colour scale is fixed from -85 to -35 dBm,
which lets you compare two maps.

The tool guesses the colours between the points and knows nothing about walls.
Places far from any point stay dark. More points make a better map.

A laptop can switch between the router's 5 GHz and 2.4 GHz radios as you walk.
Mine did, once. The map marks such a point, because its number does not compare
with the others.

## What it does not do

- Measure download speed. You get signal strength only.
- Map other networks. It sees the one the laptop is connected to.

I have not tried the page in a browser on a Linux desktop or on Windows. There I
checked the readings alone, on a Raspberry Pi and on Windows 10. Windows reports
nothing stronger than about -50 dBm, so the rooms near the router look alike.

To find out which channel your router should use, run the
[Wi-Fi scanner](wifi-scanner.md).

The plan and the points stay in your browser. The page answers only your own computer.

If you want something other than PHP, look at
[python-wifi-survey-heatmap](https://github.com/jantman/python-wifi-survey-heatmap)
for Linux or [wifi-heatmapper](https://github.com/hnykda/wifi-heatmapper).

I maintain PHP WiFi. The code is
[on GitHub](https://github.com/sanchescom/php-wifi) under the MIT licence.
