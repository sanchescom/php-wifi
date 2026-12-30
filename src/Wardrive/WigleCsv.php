<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Wardrive;

use Sanchescom\WiFi\Value\Band;
use Sanchescom\WiFi\Value\Security;

/** The file wigle.net takes, version 1.6 of its format. A row for every time an access point was heard. */
final class WigleCsv
{
    private const COLUMNS = 'MAC,SSID,AuthMode,FirstSeen,Channel,Frequency,RSSI,CurrentLatitude,CurrentLongitude,'
        . 'AltitudeMeters,AccuracyMeters,RCOIs,MfgrId,Type';
    /** How far off the car's own position is; the format wants a number and a GPX file has none. */
    private const ACCURACY_METRES = 10;

    public static function of(Survey $survey): string
    {
        $moving = [];

        foreach ($survey->places as $place) {
            $moving[$place->best->bssid] = $place->moving;
        }

        $rows = [
            'WigleWifi-1.6,appRelease=1,model=php-wifi,release=1,device=php-wifi,display=,board=,brand=,'
                . 'star=Sol,body=3,subBody=0',
            self::COLUMNS,
        ];

        foreach ($survey->sightings as $spot) {
            $sighting = $spot['sighting'];

            // "_nomap" in a name asks not to be mapped, and a car has no place on a map.
            if ($moving[$sighting->bssid] || str_contains($sighting->ssid, '_nomap')) {
                continue;
            }

            // A stranger's name that a spreadsheet would run as a formula. Left out, since wigle.net needs
            // names as they are and an altered one would be wrong there. Anywhere a cell could begin: some
            // spreadsheets split at a semicolon as well.
            if (preg_match('/(^|[;,\t\r\n])[\s"]*[=+\-@\t\r]/', $sighting->ssid) === 1) {
                continue;
            }

            $rows[] = implode(',', [
                $sighting->bssid,
                self::quote($sighting->ssid),
                self::authMode($sighting->security),
                gmdate('Y-m-d H:i:s', (int) $spot['time']),
                (string) Band::fromFrequency($sighting->frequency)?->channelForFrequency($sighting->frequency),
                (string) $sighting->frequency,
                (string) (int) round($sighting->dbm),
                sprintf('%.6F', $spot['lat']),
                sprintf('%.6F', $spot['lon']),
                (string) (int) round($spot['ele'] ?? 0),
                (string) self::ACCURACY_METRES,
                '',
                '',
                'WIFI',
            ]);
        }

        return implode("\n", $rows) . "\n";
    }

    private static function quote(string $value): string
    {
        return strpbrk($value, "\",\r\n") === false ? $value : '"' . str_replace('"', '""', $value) . '"';
    }

    private static function authMode(Security $security): string
    {
        return match ($security) {
            Security::WPA3 => '[WPA3-SAE][ESS]',
            Security::WPA2 => '[WPA2][ESS]',
            Security::WPA => '[WPA][ESS]',
            Security::WEP => '[WEP][ESS]',
            Security::Open, Security::Unknown => '[ESS]',
        };
    }
}
