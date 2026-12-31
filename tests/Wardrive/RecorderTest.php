<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Test\Wardrive;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sanchescom\WiFi\Exception\PermissionDenied;
use Sanchescom\WiFi\Shell\Command;
use Sanchescom\WiFi\Test\Support\FakeCommandRunner;
use Sanchescom\WiFi\Wardrive\Recorder;
use Sanchescom\WiFi\Wardrive\Recording;
use Sanchescom\WiFi\Wardrive\Scan;
use Sanchescom\WiFi\Wardrive\Sighting;

final class RecorderTest extends TestCase
{
    private const DUMP = __DIR__ . '/../Fixtures/iw/ScanDump.txt';
    private const BUSY = ['output' => '', 'exit' => 240, 'stderr' => 'command failed: Device or resource busy (-16)'];
    private const HUNG = ['output' => '', 'exit' => 124];
    private const NO_CHANNEL = ['output' => '', 'exit' => 234, 'stderr' => 'command failed: Invalid argument (-22)'];
    private const NOT_ROOT = ['output' => '', 'exit' => 255, 'stderr' => 'command failed: Operation not permitted (-1)'];

    /** @param string|array{output: string, exit?: int, stderr?: string}|list<string|array{output: string, exit?: int, stderr?: string}> $scan */
    private static function runner(string|array $scan): FakeCommandRunner
    {
        return new FakeCommandRunner([
            'which' => "/usr/sbin/iw\n",
            'wlan0 scan' => $scan,
            'wlan0 scan dump' => self::DUMP,
        ]);
    }

    private static function recorder(FakeCommandRunner $runner): Recorder
    {
        return new Recorder($runner, 'wlan0', 'boot-1', busyPauseMs: 0);
    }

    /** @return list<string> the scans asked for, without the dumps */
    private static function scans(FakeCommandRunner $runner): array
    {
        $lines = array_map(static fn (Command $command): string => $command->describe(), $runner->commands);

        return array_values(array_filter(
            $lines,
            static fn (string $line): bool => str_contains($line, ' scan') && !str_contains($line, 'dump'),
        ));
    }

    #[Test]
    public function it_keeps_only_what_this_scan_heard(): void
    {
        $scan = self::recorder(self::runner(''))->scan();

        $this->assertTrue($scan->ok);
        $this->assertSame('boot-1', $scan->boot);
        // "Home" was heard 912 ms before the end of a scan that took no time at all.
        $this->assertSame(
            ['Café <b>', '', 'Old', 'Older'],
            array_map(static fn (Sighting $sighting): string => $sighting->ssid, $scan->sightings),
        );
    }

    #[Test]
    public function every_scan_has_a_time_limit_and_every_tenth_covers_all_channels(): void
    {
        $runner = self::runner('');
        $recorder = self::recorder($runner);

        for ($i = 0; $i < 10; $i++) {
            $recorder->scan();
        }

        $scans = self::scans($runner);
        $this->assertCount(10, $scans);
        $this->assertCount(9, array_filter($scans, static fn (string $line): bool => str_contains($line, 'freq')));
        $this->assertStringNotContainsString('freq', $scans[9]);

        foreach ($runner->commands as $command) {
            $this->assertContains($command->program, ['which', 'timeout']);
        }
    }

    #[Test]
    public function a_busy_radio_is_tried_again_and_a_hung_scan_is_not(): void
    {
        $busy = self::runner([self::BUSY, self::BUSY, '']);
        $this->assertTrue(self::recorder($busy)->scan()->ok);
        $this->assertCount(3, self::scans($busy));

        $hung = self::runner(self::HUNG);
        $scan = self::recorder($hung)->scan();
        $this->assertFalse($scan->ok);
        $this->assertSame([], $scan->sightings);
        $this->assertCount(1, self::scans($hung));
    }

    #[Test]
    public function a_radio_without_5_ghz_gets_all_its_channels_from_then_on(): void
    {
        $runner = self::runner([self::NO_CHANNEL, '']);
        $recorder = self::recorder($runner);

        $this->assertTrue($recorder->scan()->ok);
        $recorder->scan();

        $this->assertSame([true, false, false], array_map(
            static fn (string $line): bool => str_contains($line, 'freq'),
            self::scans($runner),
        ));
    }

    #[Test]
    public function without_root_it_says_so(): void
    {
        $this->expectException(PermissionDenied::class);
        $this->expectExceptionMessage('sudo');

        self::recorder(self::runner(self::NOT_ROOT))->scan();
    }

    #[Test]
    public function a_recording_survives_a_line_cut_by_a_power_failure(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'wardrive');
        $scan = self::recorder(self::runner(''))->scan();

        try {
            (new Recording($file))->add($scan);
            file_put_contents($file, '{"boot":"boot-1","mono":12.5,"ti', FILE_APPEND);
            (new Recording($file))->add($scan);

            $read = iterator_to_array(Recording::read($file), false);
        } finally {
            unlink($file);
        }

        $this->assertCount(2, $read);
        $this->assertContainsOnlyInstancesOf(Scan::class, $read);
        $this->assertSame($scan->toJson(), $read[1]->toJson());
    }
}
