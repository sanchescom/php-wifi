<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Wardrive;

use Sanchescom\WiFi\Value\Security;

/** The map as one HTML file that loads nothing from anywhere. */
final class MapPage
{
    /** @param list<array{0: int, 1: string, 2: list<array{0: float, 1: float}>}> $streets */
    public static function of(Survey $survey, array $streets = []): string
    {
        $data = json_encode([
            'places' => array_map(static fn (Place $place): array => [
                round($place->lat, 6),
                round($place->lon, 6),
                $place->ssid,
                (int) round($place->best->dbm),
                $place->best->frequency,
                $place->best->security->value,
                match (true) {
                    $place->moving => 'moving',
                    $place->best->security === Security::Open => 'open',
                    default => 'secured',
                },
            ], $survey->places),
            'route' => array_map(static fn (array $line): array => array_map(
                static fn (array $spot): array => [round($spot['lat'], 6), round($spot['lon'], 6)],
                $line,
            ), $survey->route),
            'streets' => $streets,
            // The names come from strangers: with every "<" escaped, none of them can end the script.
        ], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);

        $template = (string) file_get_contents(dirname(__DIR__, 2) . '/templates/wardrive-map.html');

        return str_replace('/*DATA*/null', $data, $template);
    }
}
