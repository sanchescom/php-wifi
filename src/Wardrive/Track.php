<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Wardrive;

use DateTimeImmutable;
use Sanchescom\WiFi\Exception\InvalidArgument;
use Throwable;

/** Where the car was and when, from the GPX file of any tracker app. */
final readonly class Track
{
    /** Longer than this without a point, and the car may have been anywhere. */
    private const MAX_GAP_SECONDS = 30;
    /** Unless it stands: trackers save few points then. */
    private const PARKED_GAP_SECONDS = 300;
    private const PARKED_METRES = 50;

    /** @param non-empty-list<array{time: float, lat: float, lon: float, ele: float|null}> $points in order of time */
    private function __construct(public array $points)
    {
    }

    /** @throws InvalidArgument when the file has no points with a time */
    public static function fromGpx(string $xml): self
    {
        if (!function_exists('simplexml_load_string')) {
            throw new InvalidArgument('Reading a GPX file needs the PHP extension "simplexml".');
        }

        $previous = libxml_use_internal_errors(true);
        $document = simplexml_load_string($xml, options: LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($document === false) {
            throw new InvalidArgument('The route is not a GPX file.');
        }

        $points = [];

        // By local name: GPX 1.0 and 1.1 differ only in the namespace.
        foreach ($document->xpath('//*[local-name()="trkpt"]') ?: [] as $point) {
            $time = $point->xpath('*[local-name()="time"]')[0] ?? null;
            $elevation = $point->xpath('*[local-name()="ele"]')[0] ?? null;

            if ($time === null || !is_numeric((string) $point['lat']) || !is_numeric((string) $point['lon'])) {
                continue;
            }

            try {
                $moment = (float) (new DateTimeImmutable((string) $time))->format('U.u');
            } catch (Throwable) {
                continue;
            }

            $points[] = [
                'time' => $moment,
                'lat' => (float) $point['lat'],
                'lon' => (float) $point['lon'],
                'ele' => $elevation !== null && is_numeric((string) $elevation) ? (float) $elevation : null,
            ];
        }

        usort($points, static fn (array $a, array $b): int => $a['time'] <=> $b['time']);

        if ($points === []) {
            throw new InvalidArgument('The GPX file has no track points with a time.');
        }

        return new self($points);
    }

    public function start(): float
    {
        return $this->points[0]['time'];
    }

    public function end(): float
    {
        return $this->points[count($this->points) - 1]['time'];
    }

    /** @return array{lat: float, lon: float, ele: float|null}|null null when the route does not say */
    public function at(float $time): ?array
    {
        if ($time < $this->start() || $time > $this->end()) {
            return null;
        }

        $low = 0;
        $high = count($this->points) - 1;

        while ($high - $low > 1) {
            $middle = intdiv($low + $high, 2);

            if ($this->points[$middle]['time'] <= $time) {
                $low = $middle;
            } else {
                $high = $middle;
            }
        }

        [$from, $to] = [$this->points[$low], $this->points[$high]];

        if (self::breaks($from, $to)) {
            return null;
        }

        $span = $to['time'] - $from['time'];
        $share = $span > 0 ? ($time - $from['time']) / $span : 0.0;

        return [
            'lat' => $from['lat'] + $share * ($to['lat'] - $from['lat']),
            'lon' => $from['lon'] + $share * ($to['lon'] - $from['lon']),
            'ele' => $from['ele'],
        ];
    }

    /** @return list<array{from: float, to: float}> where the tracker was off or paused */
    public function pauses(): array
    {
        $pauses = [];

        foreach ($this->points as $index => $point) {
            if ($index > 0 && self::breaks($this->points[$index - 1], $point)) {
                $pauses[] = ['from' => $this->points[$index - 1]['time'], 'to' => $point['time']];
            }
        }

        return $pauses;
    }

    /** @return list<list<array{lat: float, lon: float}>> the route as lines, broken at the pauses */
    public function lines(): array
    {
        $lines = [];
        $line = [];

        foreach ($this->points as $index => $point) {
            if ($index > 0 && self::breaks($this->points[$index - 1], $point)) {
                $lines[] = $line;
                $line = [];
            }

            $line[] = ['lat' => $point['lat'], 'lon' => $point['lon']];
        }

        $lines[] = $line;

        return $lines;
    }

    /**
     * Metres. On a flat map, which is off by well under a metre over the few hundred metres asked about.
     *
     * @param array{lat: float, lon: float, ...<string, mixed>} $a
     * @param array{lat: float, lon: float, ...<string, mixed>} $b
     */
    public static function distance(array $a, array $b): float
    {
        return 111320 * hypot($a['lat'] - $b['lat'], ($a['lon'] - $b['lon']) * cos(deg2rad($a['lat'])));
    }

    /**
     * @param array{time: float, lat: float, lon: float, ...<string, mixed>} $from
     * @param array{time: float, lat: float, lon: float, ...<string, mixed>} $to
     */
    private static function breaks(array $from, array $to): bool
    {
        $seconds = $to['time'] - $from['time'];

        return $seconds > self::MAX_GAP_SECONDS
            && ($seconds > self::PARKED_GAP_SECONDS || self::distance($from, $to) > self::PARKED_METRES);
    }
}
