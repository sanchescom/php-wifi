<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Wardrive;

/** An access point on the map: the spot on the road where it was heard best, not the router itself. */
final readonly class Place
{
    public function __construct(
        public Sighting $best,
        public string $ssid,
        public float $lat,
        public float $lon,
        public int $heard,
        public bool $moving,
    ) {
    }
}
