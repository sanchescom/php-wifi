<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Test\Wardrive;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sanchescom\WiFi\Test\Support\FakeCommandRunner;
use Sanchescom\WiFi\Value\Security;
use Sanchescom\WiFi\Wardrive\LivePage;
use Sanchescom\WiFi\Wardrive\Recording;
use Sanchescom\WiFi\Wardrive\Scan;
use Sanchescom\WiFi\Wardrive\Sighting;
use Sanchescom\WiFi\Wardrive\Streets;

final class LivePageTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'wardrive');
        $recording = new Recording($this->file);
        $recording->add(new Scan('old', 900, 1, true, [
            new Sighting('02:00:00:00:00:09', 'Yesterday', 2412, -50, Security::Open),
        ]));
        $recording->add(new Scan('now', 100, 1, true, [
            new Sighting('02:00:00:00:00:01', '<b>Bold</b>', 2412, -70, Security::Open),
            new Sighting('02:00:00:00:00:02', '', 5180, -60, Security::WPA2),
        ]));
        $recording->add(new Scan('now', 102, 1, false, []));
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    private function page(float $now, string $throttled = '0x0'): string
    {
        $runner = new FakeCommandRunner(['vcgencmd' => 'throttled=' . $throttled . "\n"]);

        return (new LivePage($this->file, $runner))->handle('172.20.10.2:8080', '/', 'now', $now)->body;
    }

    #[Test]
    public function it_shows_this_drive_only_and_escapes_the_names(): void
    {
        $page = $this->page(103);

        $this->assertStringContainsString('<b>2</b> access points', $page);
        $this->assertStringContainsString('Recording, last scan 1 s ago', $page);
        $this->assertStringContainsString('open: 1 · scans: 2 · failed: 1', $page);
        $this->assertStringContainsString('&lt;b&gt;Bold&lt;/b&gt;', $page);
        $this->assertStringContainsString('<i>hidden</i>', $page);
        $this->assertStringNotContainsString('Yesterday', $page);
        $this->assertStringNotContainsString('{{', $page);
    }

    #[Test]
    public function it_says_when_the_recording_stands_still_or_the_power_is_weak(): void
    {
        $this->assertStringContainsString('NOT RECORDING, last scan 60 s ago', $this->page(162));
        $this->assertStringContainsString('Power: too low now', $this->page(103, '0x50005'));
        $this->assertStringContainsString('was too low before', $this->page(103, '0x50000'));
        $this->assertStringContainsString('Power: fine<', $this->page(103));
    }

    #[Test]
    public function a_foreign_domain_pointed_at_the_device_gets_nothing(): void
    {
        $page = new LivePage($this->file, new FakeCommandRunner(['vcgencmd' => '']));
        $status = static fn (string $host): int => $page->handle($host, '/', 'now', 103)->status;

        $this->assertSame([403, 403, 403], array_map($status, ['evil.example:8080', '1.2.3.4.evil.example', '']));
        $this->assertSame([200, 200], array_map($status, ['172.20.10.2:8080', 'femus-pi.local:8080']));
    }

    #[Test]
    public function the_question_to_openstreetmap_is_rounded_outwards(): void
    {
        $query = Streets::query(10.0123, -20.0123, 10.0456, -20.0011);

        $this->assertStringContainsString('(10.00,-20.05,10.05,-20.00)', $query);

        $way = static fn (string $kind, float $lat): array => [
            'tags' => ['highway' => $kind, 'name' => 'A <street>'],
            'geometry' => [['lat' => $lat, 'lon' => 5.0], ['lat' => $lat, 'lon' => 5.001]],
        ];
        $answer = (string) json_encode(['elements' => [$way('primary', 1.5), $way('residential', 3.0)]]);

        $this->assertSame(
            [[2, 'A <street>', [[1.5, 5.0], [1.5, 5.001]]]],
            Streets::parse($answer, 1.0, 4.0, 2.0, 6.0),
        );
    }
}
