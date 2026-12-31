<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Wardrive;

use Sanchescom\WiFi\Exception\InvalidArgument;

/**
 * Puts the access points of a recording on the route.
 *
 * @phpstan-type Spot array{
 *     time: float, lat: float, lon: float, ele: float|null, sighting: Sighting
 * }
 */
final readonly class Survey
{
    /** Names that cars, phones and dash cameras give their own hotspots. */
    private const MOVING_NAME = '/^(my ?(GMC|Chevrolet|Buick|Cadillac)|(GMC|CHEVROLET|Buick|Cadillac) ?\d|Audi_MMI'
        . '|My VW|MBUX|Altima-|Nissan_HotSpot|CARLINK|CarPlay|SYNC_|DIRECT-..-Car|Dash-?Cam|SM-[A-Z]\d|Galaxy '
        . '|iPhone|Android|Pixel|Hotspot\w{4}$|WiFi Hotspot|WiCAN)/i';
    /** Nothing that stands still is heard from two spots this far apart. */
    private const MOVING_METRES = 400;
    /** Heard again after this long: the same road a second time. */
    private const SECOND_PASS_SECONDS = 60;
    private const MIN_SECOND_PASSES = 20;
    private const MAX_SHIFT_SECONDS = 10;
    /** A phone knows its place no better than this, so a smaller gain means nothing. */
    private const MIN_GAIN_METRES = 5;

    /**
     * @param list<Place> $places
     * @param list<Spot> $sightings
     * @param list<list<array{lat: float, lon: float}>> $route
     * @param int $unplaced access points heard only where the route has no points
     * @param float|null $passOffset median metres between two passes; null when too few roads were driven twice
     */
    private function __construct(
        public array $places,
        public array $sightings,
        public array $route,
        public int $unplaced,
        public float $shift,
        public bool $shiftIsFitted,
        public ?float $passOffset,
    ) {
    }

    /**
     * @param iterable<Scan> $scans
     * @param float|null $shift seconds added to the recording's time; null to work it out
     * @param int $hideHome metres around both ends of the route to leave out, with everything that moves
     *
     * @throws InvalidArgument when the recording and the route do not share any time
     */
    public static function of(iterable $scans, Track $track, ?float $shift = null, int $hideHome = 0): self
    {
        $timed = self::onOneClock($scans);

        if ($timed === []) {
            throw new InvalidArgument('The recording has no scans in it.');
        }

        $fitted = $shift === null ? self::fitShift($timed, $track) : null;
        $shift ??= $fitted ?? 0.0;
        $heard = self::place($timed, $track, $shift);

        if ($heard === []) {
            throw new InvalidArgument(sprintf(
                'No scan falls on the route: the recording runs %s to %s, the route %s to %s (UTC).'
                . ' If one clock was wrong, give the difference in seconds with --shift.',
                gmdate('Y-m-d H:i', (int) min(array_column($timed, 'time'))),
                gmdate('Y-m-d H:i', (int) max(array_column($timed, 'time'))),
                gmdate('Y-m-d H:i', (int) $track->start()),
                gmdate('Y-m-d H:i', (int) $track->end()),
            ));
        }

        $everything = [];

        foreach ($timed as $scan) {
            foreach ($scan['sightings'] as $sighting) {
                $everything[$sighting->bssid] = true;
            }
        }

        $unplaced = count($everything) - count($heard);
        $offsets = self::passOffsets($heard);
        $places = [];
        $sightings = [];
        $ends = [$track->points[0], $track->points[count($track->points) - 1]];

        foreach ($heard as $times) {
            $place = self::summarise($times);

            if ($hideHome > 0) {
                // A phone or a car that came along was heard at home as well, and its name may say whose it is.
                if ($place->moving || self::anyNear($times, $ends, $hideHome)) {
                    continue;
                }
            }

            $places[] = $place;
            array_push($sightings, ...$times);
        }

        usort($sightings, static fn (array $a, array $b): int => $a['time'] <=> $b['time']);

        return new self(
            $places,
            $sightings,
            self::routeWithout($track, $ends, $hideHome),
            $unplaced,
            $shift,
            $fitted !== null,
            count($offsets) >= self::MIN_SECOND_PASSES ? self::median($offsets) : null,
        );
    }

    /**
     * The last wall clock of a boot is its best one, since NTP may have set it on the way. The earlier scans are
     * counted back from it on the monotonic clock.
     *
     * @param iterable<Scan> $scans
     * @return list<array{time: float, sightings: list<Sighting>}>
     */
    private static function onOneClock(iterable $scans): array
    {
        $list = [];
        $offset = [];

        foreach ($scans as $scan) {
            $list[] = $scan;
            $offset[$scan->boot] = $scan->time - $scan->monotonic;
        }

        return array_map(
            static fn (Scan $scan): array => [
                'time' => $scan->monotonic + $offset[$scan->boot],
                'sightings' => $scan->sightings,
            ],
            $list,
        );
    }

    /**
     * @param list<array{time: float, sightings: list<Sighting>}> $scans
     * @return array<string, non-empty-list<Spot>>
     */
    private static function place(array $scans, Track $track, float $shift): array
    {
        $heard = [];

        foreach ($scans as $scan) {
            $time = $scan['time'] + $shift;
            $spot = $track->at($time);

            if ($spot === null) {
                continue;
            }

            foreach ($scan['sightings'] as $sighting) {
                $heard[$sighting->bssid][] = ['time' => $time, ...$spot, 'sighting' => $sighting];
            }
        }

        return $heard;
    }

    /**
     * A clock that is seconds off, or a phone whose position lags, moves every access point along the road: one way
     * on the way there, the other way on the way back. The right shift is the one that brings the two together.
     *
     * @param list<array{time: float, sightings: list<Sighting>}> $scans
     */
    private static function fitShift(array $scans, Track $track): ?float
    {
        $medians = [];

        for ($half = -2 * self::MAX_SHIFT_SECONDS; $half <= 2 * self::MAX_SHIFT_SECONDS; $half++) {
            $offsets = self::passOffsets(self::place($scans, $track, $half / 2));

            if (count($offsets) >= self::MIN_SECOND_PASSES) {
                $medians[$half] = self::median($offsets);
            }
        }

        if (!isset($medians[0])) {
            return null;
        }

        $best = (int) array_search(min($medians), $medians, true);

        // At the edge there is no minimum, and without a clear gain it is noise, as when both passes went one way.
        $clear = $medians[0] - $medians[$best] > max(self::MIN_GAIN_METRES, 0.2 * $medians[0]);

        return $clear && abs($best) < 2 * self::MAX_SHIFT_SECONDS ? $best / 2 : null;
    }

    /**
     * @param array<string, non-empty-list<Spot>> $heard
     * @return list<float> metres between the first two passes, for every access point that had two
     */
    private static function passOffsets(array $heard): array
    {
        $offsets = [];

        foreach ($heard as $times) {
            $passes = [[$times[0]]];

            for ($index = 1; $index < count($times); $index++) {
                if ($times[$index]['time'] - $times[$index - 1]['time'] > self::SECOND_PASS_SECONDS) {
                    $passes[] = [$times[$index]];
                } else {
                    $passes[count($passes) - 1][] = $times[$index];
                }
            }

            if (count($passes) < 2) {
                continue;
            }

            $metres = Track::distance(self::centre($passes[0]), self::centre($passes[1]));

            if ($metres <= self::MOVING_METRES) {
                $offsets[] = $metres;
            }
        }

        return $offsets;
    }

    /** @param non-empty-list<Spot> $times */
    private static function summarise(array $times): Place
    {
        $centre = self::centre($times);
        $best = $times[0]['sighting'];
        $ssid = '';
        $moving = false;

        foreach ($times as $time) {
            $sighting = $time['sighting'];
            $best = $sighting->dbm > $best->dbm ? $sighting : $best;
            $ssid = $sighting->ssid !== '' ? $sighting->ssid : $ssid;
            // Half of it from the middle: the two farthest spots are then the whole of it apart.
            $moving = $moving || Track::distance($time, $centre) > self::MOVING_METRES / 2;
        }

        return new Place(
            $best,
            $ssid,
            $centre['lat'],
            $centre['lon'],
            count($times),
            $moving || preg_match(self::MOVING_NAME, $ssid) === 1,
        );
    }

    /**
     * The middle of where it was heard, a strong signal counting for more.
     *
     * @param non-empty-list<Spot> $times
     * @return array{lat: float, lon: float}
     */
    private static function centre(array $times): array
    {
        $lat = $lon = $sum = 0.0;

        foreach ($times as $time) {
            $weight = 10 ** ($time['sighting']->dbm / 20);
            $lat += $weight * $time['lat'];
            $lon += $weight * $time['lon'];
            $sum += $weight;
        }

        return ['lat' => $lat / $sum, 'lon' => $lon / $sum];
    }

    /**
     * @param list<array{lat: float, lon: float, ...<string, mixed>}> $spots
     * @param list<array{lat: float, lon: float, ...<string, mixed>}> $ends
     */
    private static function anyNear(array $spots, array $ends, int $metres): bool
    {
        foreach ($spots as $spot) {
            foreach ($ends as $end) {
                if (Track::distance($spot, $end) <= $metres) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param list<array{lat: float, lon: float, ...<string, mixed>}> $ends
     * @return list<list<array{lat: float, lon: float}>>
     */
    private static function routeWithout(Track $track, array $ends, int $hideHome): array
    {
        $lines = [];

        foreach ($track->lines() as $line) {
            $part = [];

            foreach ($line as $spot) {
                if ($hideHome > 0 && self::anyNear([$spot], $ends, $hideHome)) {
                    $lines[] = $part;
                    $part = [];

                    continue;
                }

                $part[] = $spot;
            }

            $lines[] = $part;
        }

        return array_values(array_filter($lines, static fn (array $line): bool => count($line) > 1));
    }

    /** @param non-empty-list<float> $values */
    private static function median(array $values): float
    {
        sort($values);

        return $values[intdiv(count($values), 2)];
    }
}
