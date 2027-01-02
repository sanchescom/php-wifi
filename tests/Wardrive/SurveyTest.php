<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Test\Wardrive;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sanchescom\WiFi\Exception\InvalidArgument;
use Sanchescom\WiFi\Value\Security;
use Sanchescom\WiFi\Wardrive\MapPage;
use Sanchescom\WiFi\Wardrive\Place;
use Sanchescom\WiFi\Wardrive\Scan;
use Sanchescom\WiFi\Wardrive\Sighting;
use Sanchescom\WiFi\Wardrive\Survey;
use Sanchescom\WiFi\Wardrive\Track;
use Sanchescom\WiFi\Wardrive\WigleCsv;
use Sanchescom\WiFi\Wardrive\WigleUpload;

/**
 * A made-up drive: 3 km north along a straight road at 10 m/s, and straight
 * back. A router stands every 50 m, heard within 60 m of it. The car's own
 * hotspot is heard all the way.
 */
final class SurveyTest extends TestCase
{
    private const START = 1_800_000_000;
    private const TURN = 300;
    private const METRE = 1 / 111320;

    private static function metresNorth(float $second): float
    {
        return 10 * ($second <= self::TURN ? $second : 2 * self::TURN - $second);
    }

    /** @param array{0: int, 1: int}|null $pause seconds the tracker was off */
    private static function track(?array $pause = null): Track
    {
        $points = '';

        for ($second = 0; $second <= 2 * self::TURN; $second++) {
            if ($pause !== null && $second > $pause[0] && $second < $pause[1]) {
                continue;
            }

            $points .= sprintf(
                '<trkpt lat="%.8F" lon="20"><ele>12.4</ele><time>%s</time></trkpt>',
                10 + self::metresNorth($second) * self::METRE,
                gmdate('Y-m-d\TH:i:s\Z', self::START + $second),
            );
        }

        return Track::fromGpx(
            '<gpx xmlns="http://www.topografix.com/GPX/1/1"><trk><trkseg>' . $points . '</trkseg></trk></gpx>',
        );
    }

    private static function router(int $number): string
    {
        return sprintf('02:00:00:00:00:%02x', $number);
    }

    /**
     * @param float $late seconds the recorder's clock is behind
     * @param float $wrongUntilSynced seconds the clock is off until NTP sets it, at the turn
     * @return list<Scan>
     */
    private static function scans(float $late = 0, float $wrongUntilSynced = 0): array
    {
        $scans = [];

        for ($second = 0; $second <= 2 * self::TURN; $second += 2) {
            $heard = [new Sighting('02:00:00:00:01:00', 'myCadillac 1', 2412, -30, Security::WPA2)];

            for ($number = 0; $number <= 60; $number++) {
                $metres = abs(self::metresNorth($second) - 50 * $number);

                if ($metres <= 60) {
                    $heard[] = new Sighting(
                        self::router($number),
                        'Router ' . $number,
                        2437,
                        -40 - $metres / 2,
                        $number === 30 ? Security::Open : Security::WPA2,
                    );
                }
            }

            $wrong = $second < self::TURN ? $wrongUntilSynced : 0;
            $scans[] = new Scan('boot', 50 + $second, self::START + $second - $late + $wrong, true, $heard);
        }

        return $scans;
    }

    /** @return array<string, float> metres north by name */
    private static function metres(Survey $survey): array
    {
        $metres = [];

        foreach ($survey->places as $place) {
            $metres[$place->ssid] = ($place->lat - 10) / self::METRE;
        }

        return $metres;
    }

    /** @return array<string, array{float}> */
    public static function clocks(): array
    {
        return ['right' => [0.0], 'behind' => [4.0], 'ahead' => [-2.5]];
    }

    #[Test]
    #[DataProvider('clocks')]
    public function a_road_driven_twice_gives_the_clock_error_away(float $late): void
    {
        $survey = Survey::of(self::scans($late), self::track());

        $this->assertEqualsWithDelta($late, $survey->shift, 0.5);
        $this->assertSame($late !== 0.0, $survey->shiftIsFitted);
        $this->assertLessThan(10, $survey->passOffset);
        $this->assertEqualsWithDelta(1500, self::metres($survey)['Router 30'], 10);
        $this->assertSame(0, $survey->unplaced);
    }

    #[Test]
    public function a_clock_set_on_the_way_counts_for_the_scans_before_it(): void
    {
        $survey = Survey::of(self::scans(wrongUntilSynced: -90), self::track(), 0.0);

        $this->assertEqualsWithDelta(1500, self::metres($survey)['Router 30'], 10);
    }

    #[Test]
    public function what_rides_along_is_marked_as_moving_and_routers_are_not(): void
    {
        $moving = array_filter(
            Survey::of(self::scans(), self::track())->places,
            static fn (Place $place): bool => $place->moving,
        );

        $this->assertSame(['myCadillac 1'], array_column($moving, 'ssid'));
    }

    #[Test]
    public function a_paused_tracker_leaves_access_points_without_a_place(): void
    {
        // Off from 1 km up to the turn and back to 1 km: the 40 routers beyond stay unknown.
        $track = self::track([100, 500]);
        $survey = Survey::of(self::scans(), $track, 0.0);

        $this->assertCount(1, $track->pauses());
        $this->assertCount(2, $survey->route);
        $this->assertEqualsWithDelta(39, $survey->unplaced, 1);
        $this->assertArrayNotHasKey('Router 30', self::metres($survey));
    }

    #[Test]
    public function a_shared_map_gives_neither_the_home_nor_the_car_away(): void
    {
        $scans = self::scans();
        // Far from home, but a phone's name may say whose it is.
        $scans[75] = new Scan('boot', 200, self::START + 150, true, [
            ...$scans[75]->sightings,
            new Sighting('02:00:00:00:03:00', 'iPhone (Ann)', 2412, -50, Security::WPA2),
        ]);
        $survey = Survey::of($scans, self::track(), hideHome: 500);
        $metres = self::metres($survey);

        $this->assertGreaterThan(500, min($metres));
        $this->assertArrayNotHasKey('myCadillac 1', $metres);
        $this->assertArrayNotHasKey('iPhone (Ann)', $metres);
        $this->assertArrayNotHasKey('Router 9', $metres);
        $this->assertArrayHasKey('Router 30', $metres);

        foreach ([...array_merge(...$survey->route), ...$survey->sightings] as $spot) {
            $this->assertGreaterThan(500, ($spot['lat'] - 10) / self::METRE);
        }

        foreach ([MapPage::of($survey), WigleCsv::of($survey)] as $file) {
            $this->assertStringContainsString('Router 30', $file);
            $this->assertStringNotContainsString('Router 9"', $file);
            $this->assertStringNotContainsString('Router 9,', $file);
            $this->assertStringNotContainsString('Cadillac 1', $file);
        }
    }

    #[Test]
    public function a_recording_from_another_day_is_refused_with_both_times(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('--shift');

        Survey::of(self::scans(86400), self::track());
    }

    #[Test]
    public function a_file_that_is_not_a_route_is_refused(): void
    {
        $this->expectException(InvalidArgument::class);

        Track::fromGpx('{"not": "xml"}');
    }

    #[Test]
    public function names_from_strangers_cannot_break_the_map_or_the_csv(): void
    {
        $scans = self::scans();
        $evil = "</script><script>alert(1)</script>,\"x\"\nend";
        $scans[100] = new Scan('boot', 250, self::START + 200, true, [
            new Sighting('02:00:00:00:02:00', $evil, 5180, -50, Security::WPA3),
            new Sighting('02:00:00:00:02:01', 'Shy_nomap', 5180, -50, Security::WPA3),
            new Sighting('02:00:00:00:02:02', '=HYPERLINK("x")', 5180, -50, Security::WPA3),
            new Sighting('02:00:00:00:02:03', 'a;=1+1;', 5180, -50, Security::WPA3),
            new Sighting('02:00:00:00:02:04', "a\n =1+1", 5180, -50, Security::WPA3),
        ]);
        $survey = Survey::of($scans, self::track(), 0.0);

        $page = MapPage::of($survey);
        $this->assertSame(1, substr_count($page, '</script>'));
        $this->assertStringNotContainsString('<script>alert', $page);
        $this->assertStringNotContainsString('/*DATA*/', $page);

        $csv = WigleCsv::of($survey);
        $this->assertStringNotContainsString('_nomap', $csv);
        $this->assertStringNotContainsString('HYPERLINK', $csv);
        $this->assertStringNotContainsString('1+1', $csv);
        $this->assertStringContainsString(
            '02:00:00:00:02:00,"</script><script>alert(1)</script>,""x""' . "\n" . 'end",[WPA3-SAE][ESS],'
            . '2027-01-15 08:03:20,36,5180,-50,',
            $csv,
        );

        // And the upload knows this file for its own: it gets as far as an address where nobody answers.
        $this->expectExceptionMessage('did not answer');
        WigleUpload::send($csv, 'name:token', 'http://127.0.0.1:1/');
    }
}
