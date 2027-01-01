<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Test\Scanner;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sanchescom\WiFi\Backend\NetshBackend;
use Sanchescom\WiFi\Backend\NetworksetupBackend;
use Sanchescom\WiFi\Backend\NmcliBackend;
use Sanchescom\WiFi\Scanner\ScannerPage;
use Sanchescom\WiFi\Scanner\Survey;
use Sanchescom\WiFi\Test\Support\FakeCommandRunner;
use Sanchescom\WiFi\Value\Band;
use Sanchescom\WiFi\Value\Bssid;
use Sanchescom\WiFi\Value\Network;
use Sanchescom\WiFi\Value\NetworkCollection;
use Sanchescom\WiFi\Value\Security;
use Sanchescom\WiFi\Value\Signal;
use Sanchescom\WiFi\WiFi;

final class ScannerTest extends TestCase
{
    private static function network(
        string $ssid,
        int $channel,
        ?float $quality,
        bool $connected = false,
        Band $band = Band::GHz2_4,
    ): Network {
        return new Network(
            ssid: $ssid,
            ssidHidden: $ssid === '' || $ssid === '<redacted>',
            bssid: null,
            channel: $channel,
            band: $band,
            frequency: null,
            signal: $quality === null ? null : Signal::fromQuality($quality),
            security: Security::WPA2,
            securityFlags: '',
            connected: $connected,
        );
    }

    /** @return array{0: array<string, array<mixed>>, 1: string} the channels by label, and the advice */
    private static function band(int $index, Network ...$networks): array
    {
        /** @var array{channels: list<array{label: string}>, advice: string} $band */
        $band = Survey::of(new NetworkCollection($networks))->toArray()['bands'][$index];

        return [array_column($band['channels'], null, 'label'), $band['advice']];
    }

    #[Test]
    public function the_freest_of_the_three_clean_channels_is_recommended(): void
    {
        [$channels, $advice] = self::band(
            0,
            self::network('Home', 1, 90, true),
            self::network('Near', 1, 80),
            self::network('Far', 6, 30),
        );

        $this->assertSame('Channel 11 is freer than 1, where you are.', $advice);
        $this->assertSame([0.8, 0.3, 0.0], array_column($channels, 'load'));
        $this->assertSame([1, 1, 0], array_column($channels, 'networks'));
    }

    #[Test]
    public function a_channel_in_between_disturbs_both_sides(): void
    {
        [$channels] = self::band(0, self::network('Between', 3, 100));

        $this->assertSame(['1' => 0.6, '3' => 1.0, '6' => 0.4, '11' => 0.0], array_map(
            static fn (array $channel): mixed => $channel['load'],
            $channels,
        ));
    }

    #[Test]
    public function the_other_band_of_the_own_router_is_not_a_neighbour(): void
    {
        $networks = [self::network('Home', 157, 90, true, Band::GHz5), self::network('Home', 1, 100)];

        $this->assertSame('Stay on channel 1. No other choice is clearly freer.', self::band(0, ...$networks)[1]);
        $this->assertSame('Stay on channels 149–161. No other choice is clearly freer.', self::band(1, ...$networks)[1]);
    }

    #[Test]
    public function hidden_names_are_not_taken_for_the_same_network(): void
    {
        $networks = [self::network('<redacted>', 157, 90, true, Band::GHz5), self::network('<redacted>', 1, 100)];

        [$channels, $advice] = self::band(0, ...$networks);

        $this->assertSame(1, $channels['1']['networks']);
        $this->assertSame('Channel 6 is the least busy.', $advice);
        $this->assertStringContainsString(
            'macOS hides the names',
            Survey::of(new NetworkCollection($networks))->toArray()['notes'][0],
        );
    }

    #[Test]
    public function a_channel_outside_the_blocks_is_still_shown(): void
    {
        [$channels, $advice] = self::band(1, self::network('Home', 165, 90, true, Band::GHz5));

        $this->assertSame(['36–48', '149–161', '165–177'], array_map(strval(...), array_keys($channels)));
        $this->assertSame('Stay on channels 165–177. No other choice is clearly freer.', $advice);
    }

    #[Test]
    public function an_access_point_heard_by_two_adapters_counts_once(): void
    {
        $heard = static fn (float $quality, bool $connected, string $ssid = 'Near', int $channel = 1) => new Network(
            ssid: $ssid,
            ssidHidden: false,
            bssid: Bssid::from('02:00:00:00:00:01'),
            channel: $channel,
            band: Band::GHz2_4,
            frequency: null,
            signal: Signal::fromQuality($quality),
            security: Security::WPA2,
            securityFlags: '',
            connected: $connected,
        );

        $this->assertSame(0.8, self::band(0, $heard(80, false), $heard(60, false))[0]['1']['load']);

        // The adapter that is on it knows its name and channel; the other one hears it louder, without a name.
        $both = new NetworkCollection([$heard(80, false, '', 11), $heard(60, true), self::network('Loud', 6, 90)]);
        $this->assertSame([['Loud', 6, false], ['Near', 1, true]], array_map(
            static fn (array $n): array => [$n['ssid'], $n['channel'], $n['connected']],
            Survey::of($both)->toArray()['networks'],
        ));
    }

    #[Test]
    public function a_reading_that_drops_for_one_scan_does_not_change_the_advice(): void
    {
        $near = new Network(
            ssid: 'Near',
            ssidHidden: false,
            bssid: Bssid::from('02:00:00:00:00:01'),
            channel: 1,
            band: Band::GHz2_4,
            frequency: null,
            signal: Signal::fromDbm(-80),
            security: Security::WPA2,
            securityFlags: '',
            connected: false,
        );
        $load = static function (mixed $before) use ($near): array {
            $survey = Survey::of(new NetworkCollection([$near]), true, ['02:00:00:00:00:01' => $before])->toArray();

            return [$survey['networks'][0]['dbm'], $survey['heard']];
        };
        $raw = ['02:00:00:00:00:01' => -80.0];

        $this->assertSame([-40.0, $raw], $load('-40'), 'and the drop itself is what the page is told to remember');
        $this->assertSame([-80.0, $raw], $load('-90'));

        foreach (['', 'x', '50', ['-40'], null] as $nonsense) {
            $this->assertSame([-80.0, $raw], $load($nonsense));
        }

        $silent = Survey::of(new NetworkCollection([new Network(
            'Near',
            false,
            $near->bssid,
            1,
            Band::GHz2_4,
            null,
            null,
            Security::WPA2,
            '',
            false,
        )]), true, $raw)->toArray();
        $this->assertSame([-80.0, []], [$silent['networks'][0]['dbm'], $silent['heard']]);

        $gone = Survey::of(new NetworkCollection([]), true, $raw)->toArray();
        $this->assertSame([], $gone['networks'], 'a network that is gone does not come back');
    }

    #[Test]
    public function no_control_byte_of_a_name_reaches_the_terminal(): void
    {
        $text = Survey::of(new NetworkCollection([self::network("A\x9b\x1b\u{9b}é", 1, 50)]))->text();

        $this->assertStringContainsString('A???é', $text);
    }

    #[Test]
    public function a_small_difference_is_not_worth_a_move(): void
    {
        [, $advice] = self::band(0, self::network('Home', 6, 90, true), self::network('Far', 6, 15));

        $this->assertSame('Stay on channel 6. No other choice is clearly freer.', $advice);
    }

    #[Test]
    public function radar_channels_are_shown_but_not_recommended(): void
    {
        [$channels, $advice] = self::band(
            1,
            self::network('A', 36, 90, false, Band::GHz5),
            self::network('B', 153, 40, false, Band::GHz5),
            self::network('C', 104, 5, false, Band::GHz5),
        );

        $this->assertSame(['36–48', '100–112', '149–161'], array_keys($channels));
        $this->assertSame('Channels 149–161 are the least busy.', $advice);
    }

    #[Test]
    public function a_silent_band_gets_no_advice(): void
    {
        $this->assertSame(
            [[], 'Nothing heard on 5 GHz. The adapter may not support it.'],
            self::band(1, self::network('A', 1, 90)),
        );
        $this->assertStringContainsString('Nothing heard on 2.4 GHz', self::band(0)[1]);
    }

    #[Test]
    public function a_network_without_a_signal_counts_as_medium_and_the_scan_says_so(): void
    {
        $networks = [self::network('A', 1, null), self::network('B', 6, 80)];

        $this->assertSame(0.5, self::band(0, ...$networks)[0]['1']['load']);
        $this->assertSame(
            ['Without a signal reading: 1 of 2. They count as medium.'],
            Survey::of(new NetworkCollection($networks))->toArray()['notes'],
        );
    }

    #[Test]
    public function a_name_cannot_steer_the_terminal(): void
    {
        $text = Survey::of(new NetworkCollection([self::network("Bad\e[2J\u{9b}Кафе", 1, 50)]))->text();

        $this->assertStringContainsString('Bad?[2J?Кафе', $text);
        $this->assertStringContainsString('1        ###                  1 other network', $text);
    }

    #[Test]
    public function the_page_and_the_scan_are_served_to_this_computer_only(): void
    {
        $page = new ScannerPage(new WiFi(new NetworksetupBackend(new FakeCommandRunner([
            'SPAirPortDataType' => __DIR__ . '/../Fixtures/darwin/SystemProfiler.txt',
        ]))));

        $this->assertStringContainsString('Wi-Fi scanner', $page->handle('127.0.0.1:8766', '/')->body);
        $this->assertStringContainsString('"ssid":"AlphaNet-foiEmE"', $page->handle('localhost:8766', '/scan')->body);
        $this->assertSame(403, $page->handle('evil.example:8766', '/scan')->status);
        $this->assertSame(404, $page->handle('localhost', '/etc/passwd')->status);
    }

    #[Test]
    public function on_windows_every_scan_of_the_page_first_makes_windows_look(): void
    {
        $runner = new FakeCommandRunner([
            'wifi-rescan.ps1' => ['output' => '', 'exit' => 1], // refused by a policy: the old list will do
            'networks mode=Bssid' => __DIR__ . '/../Fixtures/windows/Networks.txt',
            'wlan show interfaces' => __DIR__ . '/../Fixtures/windows/Interfaces.txt',
        ]);

        $response = (new ScannerPage(new WiFi(new NetshBackend($runner))))->handle('localhost', '/scan');

        $this->assertSame(200, $response->status);
        $this->assertSame(['powershell', 'cmd', 'cmd'], array_column($runner->commands, 'program'));
        $this->assertFileExists((string) array_slice($runner->commands[0]->arguments, -1)[0]);
    }

    #[Test]
    public function on_linux_a_list_that_may_not_be_refreshed_is_called_old(): void
    {
        $page = static function (string $right): array {
            $runner = new FakeCommandRunner([
                'general permissions' => "org.freedesktop.NetworkManager.wifi.share.open:no\n"
                    . "org.freedesktop.NetworkManager.wifi.scan:$right\n",
                'device wifi list' => __DIR__ . '/../Fixtures/linux/Networks.txt',
            ]);
            $body = (new ScannerPage(new WiFi(new NmcliBackend($runner))))->handle('localhost', '/scan')->body;

            return [str_contains($body, 'run the scanner with sudo'), count($runner->commands)];
        };

        $this->assertSame([true, 2], $page('auth'), 'the right and the old list');
        $this->assertSame([false, 3], $page('yes'), 'with a new search in between');
    }

    #[Test]
    public function a_failed_scan_is_an_error_the_page_can_show(): void
    {
        $page = new ScannerPage(new WiFi(new NetworksetupBackend(new FakeCommandRunner([
            'SPAirPortDataType' => ['output' => 'no radio', 'exit' => 1],
        ]))));

        $response = $page->handle('localhost', '/scan');

        $this->assertSame(500, $response->status);
        $this->assertStringContainsString('"error":', $response->body);
    }

    #[Test]
    public function a_name_that_is_no_text_does_not_break_the_answer(): void
    {
        $body = \Sanchescom\WiFi\Provision\Response::json(['ssid' => "caf\xe9"])->body;

        $this->assertSame("{\"ssid\":\"caf\u{fffd}\"}", $body);
    }
}
