<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Backend;

interface SupportsRescan
{
    /**
     * Has the system look for networks now, and waits for it. Only for a system whose `scan()` prints
     * what was heard last without looking again. Best effort: where it fails, the old list stays.
     */
    public function rescan(): void;
}
