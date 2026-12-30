<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Value;

/** The connection this device has right now, as its own radio hears it. */
final readonly class Link
{
    public function __construct(public Signal $signal, public ?Band $band = null, public ?int $channel = null)
    {
    }
}
