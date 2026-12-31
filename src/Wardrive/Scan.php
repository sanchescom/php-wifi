<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Wardrive;

/**
 * One line of a recording. A Raspberry Pi has no clock that survives a power
 * cut, and NTP moves the time in the middle of a drive, so a scan carries the
 * monotonic clock and the boot it belongs to beside the wall clock.
 */
final readonly class Scan
{
    /** @param list<Sighting> $sightings */
    public function __construct(
        public string $boot,
        public float $monotonic,
        public float $time,
        public bool $ok,
        public array $sightings,
    ) {
    }

    public function toJson(): string
    {
        return json_encode([
            'boot' => $this->boot,
            'mono' => round($this->monotonic, 3),
            'time' => round($this->time, 3),
            'ok' => $this->ok,
            'aps' => array_map(static fn (Sighting $sighting): array => $sighting->toArray(), $this->sightings),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    /** Null for a line that is not a scan: a power cut leaves half a line behind. */
    public static function fromJson(string $line): ?self
    {
        $data = json_decode($line, true);

        if (
            !is_array($data)
            || !is_string($data['boot'] ?? null)
            || !is_numeric($data['mono'] ?? null)
            || !is_numeric($data['time'] ?? null)
            || !is_array($data['aps'] ?? null)
        ) {
            return null;
        }

        return new self(
            $data['boot'],
            (float) $data['mono'],
            (float) $data['time'],
            ($data['ok'] ?? null) === true,
            array_values(array_filter(array_map(Sighting::fromArray(...), $data['aps']))),
        );
    }
}
