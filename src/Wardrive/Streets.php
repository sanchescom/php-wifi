<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Wardrive;

use RuntimeException;

/**
 * The streets under a map, from OpenStreetMap. The server learns the area
 * asked for, which is why nothing calls this unless `--streets` is given,
 * and why the area is rounded outwards to about 5 km.
 */
final class Streets
{
    private const URL = 'https://overpass-api.de/api/interpreter';
    private const GRID = 0.05;
    private const KINDS = 'motorway|trunk|primary|secondary|tertiary|unclassified|residential'
        . '|motorway_link|trunk_link|primary_link|secondary_link';

    /**
     * @param list<Place> $places
     * @return list<array{0: int, 1: string, 2: list<array{0: float, 1: float}>}> width 0–2, name, points
     *
     * @throws RuntimeException when the server cannot be reached or refuses
     */
    public static function around(array $places): array
    {
        if ($places === []) {
            return [];
        }

        $lat = array_map(static fn (Place $place): float => $place->lat, $places);
        $lon = array_map(static fn (Place $place): float => $place->lon, $places);
        $answer = @file_get_contents(self::URL, false, stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\nUser-Agent: wifi-wardrive",
            'content' => http_build_query(['data' => self::query(min($lat), min($lon), max($lat), max($lon))]),
            'timeout' => 90,
        ]]));

        if ($answer === false) {
            throw new RuntimeException('OpenStreetMap did not answer.');
        }

        return self::parse($answer, min($lat) - 0.01, min($lon) - 0.015, max($lat) + 0.01, max($lon) + 0.015);
    }

    public static function query(float $south, float $west, float $north, float $east): string
    {
        return sprintf(
            '[out:json][timeout:80];way["highway"~"^(%s)$"](%.2F,%.2F,%.2F,%.2F);out geom tags;',
            self::KINDS,
            floor($south / self::GRID) * self::GRID,
            floor($west / self::GRID) * self::GRID,
            ceil($north / self::GRID) * self::GRID,
            ceil($east / self::GRID) * self::GRID,
        );
    }

    /**
     * @return list<array{0: int, 1: string, 2: list<array{0: float, 1: float}>}> only streets that touch the area
     *
     * @throws RuntimeException when the answer is not what was asked for
     */
    public static function parse(string $json, float $south, float $west, float $north, float $east): array
    {
        $data = json_decode($json, true);

        if (!is_array($data) || !is_array($data['elements'] ?? null)) {
            throw new RuntimeException('OpenStreetMap sent an answer that is not a map.');
        }

        $streets = [];

        foreach ($data['elements'] as $way) {
            if (!is_array($way) || !is_array($way['geometry'] ?? null) || !is_array($way['tags'] ?? null)) {
                continue;
            }

            $points = [];
            $inside = false;

            foreach ($way['geometry'] as $point) {
                if (!is_array($point) || !is_numeric($point['lat'] ?? null) || !is_numeric($point['lon'] ?? null)) {
                    continue;
                }

                [$lat, $lon] = [(float) $point['lat'], (float) $point['lon']];
                $points[] = [round($lat, 5), round($lon, 5)];
                $inside = $inside || $lat > $south && $lat < $north && $lon > $west && $lon < $east;
            }

            if ($inside) {
                $kind = is_string($way['tags']['highway'] ?? null) ? $way['tags']['highway'] : '';
                $name = is_string($way['tags']['name'] ?? null) ? $way['tags']['name'] : '';
                $streets[] = [
                    match (true) {
                        preg_match('/^(motorway|trunk|primary)/', $kind) === 1 => 2,
                        preg_match('/^(secondary|tertiary)/', $kind) === 1 => 1,
                        default => 0,
                    },
                    $name,
                    $points,
                ];
            }
        }

        return $streets;
    }
}
