<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Backend;

use Sanchescom\WiFi\Value\Link;

interface SupportsLink
{
    /**
     * The current connection, read without a scan: fast enough to ask several
     * times a second. Null when the device is not connected.
     */
    public function link(): ?Link;
}
