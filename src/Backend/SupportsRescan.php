<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Backend;

interface SupportsRescan
{
    /**
     * Has the system look for networks now, and waits for it. Only for a system whose `scan()` may print
     * what was heard last without looking again.
     *
     * @return bool false when the system would not, and the next `scan()` may be minutes old
     */
    public function rescan(): bool;
}
