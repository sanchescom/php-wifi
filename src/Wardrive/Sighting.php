<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Wardrive;

use Sanchescom\WiFi\Value\Security;

/** One access point as heard in one scan. An empty SSID is a hidden network. */
final readonly class Sighting
{
    public function __construct(
        public string $bssid,
        public string $ssid,
        public int $frequency,
        public float $dbm,
        public Security $security,
        public int $ageMs = 0,
    ) {
    }

    /** @return array<string, int|float|string> */
    public function toArray(): array
    {
        return [
            'bssid' => $this->bssid,
            'ssid' => $this->ssid,
            'mhz' => $this->frequency,
            'dbm' => $this->dbm,
            'security' => $this->security->value,
        ];
    }

    /** Null for anything that is not a sighting: a recording is a file, and files get edited and cut short. */
    public static function fromArray(mixed $data): ?self
    {
        if (
            !is_array($data)
            || !is_string($data['bssid'] ?? null)
            || preg_match('/^([0-9a-f]{2}:){5}[0-9a-f]{2}$/', $data['bssid']) !== 1
            || !is_string($data['ssid'] ?? null)
            || !is_int($data['mhz'] ?? null)
            || !is_numeric($data['dbm'] ?? null)
            || !is_string($data['security'] ?? null)
        ) {
            return null;
        }

        return new self(
            $data['bssid'],
            $data['ssid'],
            $data['mhz'],
            (float) $data['dbm'],
            Security::tryFrom($data['security']) ?? Security::Unknown,
        );
    }
}
