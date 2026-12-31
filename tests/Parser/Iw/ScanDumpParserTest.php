<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Test\Parser\Iw;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sanchescom\WiFi\Parser\Iw\ScanDumpParser;
use Sanchescom\WiFi\Wardrive\Sighting;

final class ScanDumpParserTest extends TestCase
{
    #[Test]
    public function it_reads_every_access_point(): void
    {
        $dump = (string) file_get_contents(__DIR__ . '/../../Fixtures/iw/ScanDump.txt');

        $this->assertSame([
            ['Home', 2412, -46.0, 'WPA2', 912],
            ['', 5785, -58.0, 'WPA2', 912],
            ['Heard long ago', 2437, -89.0, 'WPA2', 12488],
            ['Café <b>', 2437, -73.0, 'Open', 300],
            ['', 5955, -61.5, 'WPA3', 300],
            ['Old', 2462, -70.0, 'WPA', 300],
            ['Older', 2462, -70.0, 'WEP', 300],
        ], array_map(
            static fn (Sighting $s): array => [$s->ssid, $s->frequency, $s->dbm, $s->security->value, $s->ageMs],
            (new ScanDumpParser())->parse($dump),
        ));
        $this->assertSame([], (new ScanDumpParser())->parse(''));
    }
}
