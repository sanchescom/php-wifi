<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Test\Heatmap;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sanchescom\WiFi\Backend\Backend;
use Sanchescom\WiFi\Backend\NetshBackend;
use Sanchescom\WiFi\Backend\NmcliBackend;
use Sanchescom\WiFi\Backend\WpaCliBackend;
use Sanchescom\WiFi\Exception\CommandFailed;
use Sanchescom\WiFi\Exception\UnsupportedOperation;
use Sanchescom\WiFi\Heatmap\HeatmapPage;
use Sanchescom\WiFi\Test\Support\FakeCommandRunner;
use Sanchescom\WiFi\Value\Band;
use Sanchescom\WiFi\Value\Link;
use Sanchescom\WiFi\WiFi;

final class HeatmapTest extends TestCase
{
    private const LINK = __DIR__ . '/../Fixtures/iw/Link.txt';

    /** @return array<string, array{class-string<NmcliBackend>|class-string<WpaCliBackend>}> */
    public static function linuxBackends(): array
    {
        return ['nmcli' => [NmcliBackend::class], 'wpa_cli' => [WpaCliBackend::class]];
    }

    private static function runner(string $link): FakeCommandRunner
    {
        return new FakeCommandRunner([
            'which' => "/usr/sbin/iw\n",
            'DEVICE,TYPE device' => "wlan0:wifi\n",
            'iw dev' => __DIR__ . '/../Fixtures/iw/Dev.txt',
            'wlan0 link' => $link,
        ]);
    }

    private static function page(string $link = self::LINK): HeatmapPage
    {
        return new HeatmapPage(new WiFi(new NmcliBackend(self::runner($link))));
    }

    /** @param class-string<NmcliBackend>|class-string<WpaCliBackend> $backend */
    #[Test]
    #[DataProvider('linuxBackends')]
    public function the_link_comes_from_iw_on_both_linux_backends(string $backend): void
    {
        $link = (new WiFi(new $backend(self::runner(self::LINK))))->link();

        $this->assertSame([-51.0, Band::GHz5, 157], [$link?->signal->dbm, $link?->band, $link?->channel]);
        $this->assertNull((new WiFi(new $backend(self::runner("Not connected.\n"))))->link());
    }

    #[Test]
    public function a_driver_without_a_signal_is_not_taken_for_a_lost_connection(): void
    {
        $response = self::page("Connected to 02:00:00:00:00:01 (on wlan0)\n\tfreq: 5785\n")->handle('localhost', '/signal');

        $this->assertSame(500, $response->status);
        $this->assertStringContainsString('does not report the signal', $response->body);
    }

    #[Test]
    public function channels_no_hotspot_may_use_are_still_named(): void
    {
        $this->assertSame(177, Band::GHz5->channelForFrequency(5885));
        $this->assertSame(2, Band::GHz6->channelForFrequency(5935));
        $this->assertSame(157, Band::GHz5->channelForFrequency(5785));
        $this->assertNull(Band::GHz5->channelForFrequency(5786));
    }

    #[Test]
    public function a_missing_iw_is_named(): void
    {
        $this->expectException(CommandFailed::class);
        $this->expectExceptionMessage('"iw" was not found');

        (new NmcliBackend(new FakeCommandRunner(['which' => ['output' => '', 'exit' => 1]])))->link();
    }

    #[Test]
    public function a_backend_that_cannot_tell_is_refused(): void
    {
        $this->expectException(UnsupportedOperation::class);

        (new WiFi($this->createStub(Backend::class)))->link();
    }

    #[Test]
    public function on_windows_the_link_comes_from_netsh(): void
    {
        $link = static fn (string $output): ?Link => (new WiFi(new NetshBackend(new FakeCommandRunner([
            'wlan show interfaces' => $output,
        ]))))->link();

        $connected = $link(__DIR__ . '/../Fixtures/windows/Interfaces.txt');

        $this->assertSame([-54.5, Band::GHz2_4, 7], [$connected?->signal->dbm, $connected?->band, $connected?->channel]);
        $this->assertNull($link("    Name : Wi-Fi\n    State : disconnected\n"));
        $this->assertSame(Band::GHz6, $link(
            "    Name : Wi-Fi\n    AP BSSID : 04:8d:38:22:78:9e\n    Band : 6 GHz\n    Channel : 37\n    Signal : 80%\n",
        )?->band);
    }

    #[Test]
    public function the_page_and_the_signal_are_served_to_this_computer_only(): void
    {
        $this->assertStringContainsString('<canvas', self::page()->handle('127.0.0.1:8765', '/')->body);
        $this->assertSame(
            '{"dbm":-51,"band":"5","channel":157}',
            self::page()->handle('localhost:8765', '/signal')->body,
        );
        $this->assertSame(403, self::page()->handle('evil.example:8765', '/signal')->status);
        $this->assertSame(404, self::page()->handle('localhost', '/etc/passwd')->status);
    }

    #[Test]
    public function no_connection_is_an_error_not_a_reading(): void
    {
        $response = self::page("Not connected.\n")->handle('localhost', '/signal');

        $this->assertSame(503, $response->status);
        $this->assertStringContainsString('not connected', $response->body);
    }
}
