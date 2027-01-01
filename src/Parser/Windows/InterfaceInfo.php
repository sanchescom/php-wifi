<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Parser\Windows;

use Sanchescom\WiFi\Value\Band;
use Sanchescom\WiFi\Value\Bssid;
use Sanchescom\WiFi\Value\Device;
use Sanchescom\WiFi\Value\Signal;

final readonly class InterfaceInfo
{
    public function __construct(
        public ?Device $device,
        public ?Bssid $connectedBssid,
        public ?string $connectedSsid,
        public ?int $channel = null,
        public ?Band $band = null,
        public ?Signal $signal = null,
        public bool $connected = false,
    ) {
    }
}
