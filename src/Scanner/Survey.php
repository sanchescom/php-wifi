<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Scanner;

use Sanchescom\WiFi\Value\Band;
use Sanchescom\WiFi\Value\Network;
use Sanchescom\WiFi\Value\NetworkCollection;
use Sanchescom\WiFi\Value\Signal;

/**
 * One scan, read for a person who wants to know which channel to put a router on.
 *
 * A channel's load is the sum of the other networks heard on it, each counted by the strength of its
 * signal: 1 for the strongest, next to nothing for one that is barely heard. The own network does not count.
 *
 * ponytail: every network is taken to be 20 MHz wide on 2.4 GHz and 80 MHz on 5 GHz, since not every
 * platform reports the width, and nothing says how much traffic a network carries.
 *
 * @phpstan-type Channel array{label: string, networks: int, load: float, current: bool, best: bool}
 */
final readonly class Survey
{
    /** The three channels of 2.4 GHz that do not touch each other. */
    private const NARROW = [1, 6, 11];

    /** The 80 MHz blocks of 5 GHz, first and last channel. */
    private const BLOCKS = [[36, 48], [52, 64], [100, 112], [116, 128], [132, 144], [149, 161], [165, 177]];

    /** The blocks to recommend: on the others a router has to make way for radar. */
    private const FREE_OF_RADAR = [36, 149];

    /** What a network without a signal reading counts for. */
    private const UNKNOWN = 0.5;

    /** A channel has to be this much freer to be worth the move; the readings jump by about as much. */
    private const WORTH_IT = 0.2;

    /**
     * @param list<Network> $networks strongest first
     * @param array<string, float> $heard dBm by BSSID, as this scan alone had it
     */
    private function __construct(
        private array $networks,
        private ?Network $connected,
        private bool $fresh,
        private array $heard,
    ) {
    }

    /**
     * @param bool $fresh false when the system would not look again, {@see \Sanchescom\WiFi\WiFi::rescan()}
     * @param array<array-key, mixed> $earlier dBm by BSSID from the scans just before this one. The strongest
     *     reading counts: the Raspberry Pi's own radio now and then reports a near access point 30 to 40 dB
     *     too weak. From the browser, so anything may be in it.
     */
    public static function of(NetworkCollection $networks, bool $fresh = true, array $earlier = []): self
    {
        $heard = [];

        // Two adapters hear the same access point; it counts once, as the adapter that is on it reports it,
        // since the other may have an old channel or no name for it. Otherwise by the stronger reading.
        foreach ($networks->sortBySignal()->sortByDesc('connected')->all() as $network) {
            $heard[$network->bssid === null ? count($heard) : (string) $network->bssid] ??= $network;
        }

        $readings = [];

        foreach ($heard as $bssid => $network) {
            if ($network->bssid === null) {
                continue;
            }

            if ($network->signal !== null) {
                $readings[(string) $bssid] = $network->signal->dbm;
            }

            $before = $earlier[$bssid] ?? null;

            if (is_numeric($before) && $before <= 0 && $before > ($network->signal->dbm ?? -INF)) {
                $heard[$bssid] = $network->withSignal(Signal::fromDbm((float) $before));
            }
        }

        return new self(
            array_values((new NetworkCollection(array_values($heard)))->sortBySignal()->all()),
            $networks->connected()->first(),
            $fresh,
            $readings,
        );
    }

    /**
     * @return array{
     *     networks: list<array<string, mixed>>,
     *     bands: list<array<string, mixed>>,
     *     notes: list<string>,
     *     heard: array<string, float>
     * }
     */
    public function toArray(): array
    {
        return [
            'networks' => array_map(fn (Network $network): array => [
                'ssid' => $network->ssidHidden || $network->ssid === '' ? null : $network->ssid,
                'channel' => $network->channel,
                'band' => $network->band?->value,
                'dbm' => $network->signal?->dbm,
                'security' => $network->security->value,
                'connected' => $network->connected,
                'own' => $this->isOwn($network),
            ], $this->networks),
            'bands' => array_map(fn (Band $band): array => [
                'band' => $band->value,
                'channels' => $channels = $this->channels($band),
                'advice' => self::advice($band, $channels),
            ], [Band::GHz2_4, Band::GHz5]),
            'notes' => $this->notes(),
            'heard' => $this->heard,
        ];
    }

    /** The same for a terminal. */
    public function text(): string
    {
        $lines = [];

        foreach ([Band::GHz2_4, Band::GHz5] as $band) {
            $channels = $this->channels($band);
            $lines[] = $band->value . ' GHz';

            foreach ($channels as $channel) {
                $lines[] = rtrim(sprintf(
                    '  %s %-20s %s%s',
                    $channel['label'] . str_repeat(' ', max(0, 8 - mb_strlen($channel['label']))),
                    str_repeat('#', min(20, (int) ceil($channel['load'] * 5))),
                    match ($channel['networks']) {
                        0 => 'no other networks',
                        1 => '1 other network',
                        default => $channel['networks'] . ' other networks',
                    },
                    $channel['current'] ? ', you are here' : '',
                ));
            }

            $lines[] = '  ' . self::advice($band, $channels);
            $lines[] = '';
        }

        foreach ($this->networks as $network) {
            $lines[] = rtrim(sprintf(
                '%4s  %-7s  %8s  %-7s  %s%s',
                $network->channel ?? '-',
                $network->band === null ? '-' : $network->band->value . ' GHz',
                $network->signal === null ? '-' : sprintf('%.0f dBm', $network->signal->dbm),
                $network->security->value,
                // A name is somebody else's text: no control characters reach the terminal.
                $network->ssidHidden || $network->ssid === ''
                    ? '(hidden)'
                    : (preg_replace('/[\x00-\x1f\x7f]|\xc2[\x80-\x9f]/', '?', mb_scrub($network->ssid, 'UTF-8')) ?? ''),
                $network->connected ? '  <- connected' : '',
            ));
        }

        foreach ($this->notes() as $note) {
            $lines[] = '';
            $lines[] = $note;
        }

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    /**
     * The channels worth a line: those to choose from, the own one, and every other one in use. None when
     * nothing at all is heard on the band, since then the adapter may not be able to hear it.
     *
     * @return list<Channel>
     */
    private function channels(Band $band): array
    {
        $heard = array_values(array_filter(
            $this->networks,
            static fn (Network $network): bool => $network->band === $band
                && $network->channel !== null,
        ));

        if ($heard === []) {
            return [];
        }

        $choices = $band === Band::GHz2_4 ? self::NARROW : self::FREE_OF_RADAR;
        $current = null;
        $slots = $choices;

        foreach ($heard as $network) {
            $slot = self::slot($band, (int) $network->channel);
            $slots[] = $slot;

            // Strongest first, but the one this computer is on wins over the router's other radios.
            if ($network->connected || ($current === null && $this->isOwn($network))) {
                $current = $slot;
            }
        }

        $slots = array_unique($slots);
        sort($slots);
        $others = array_filter($heard, fn (Network $network): bool => !$this->isOwn($network));
        $loads = [];

        foreach ($slots as $slot) {
            $loads[$slot] = array_sum(array_map(
                static fn (Network $network): float => self::weight($network)
                    * self::overlap($band, $slot, self::slot($band, (int) $network->channel)),
                $others,
            ));
        }

        $best = $choices[0];

        foreach ($choices as $choice) {
            $best = $loads[$choice] < $loads[$best] ? $choice : $best;
        }

        if ($current !== null && $loads[$current] - $loads[$best] < self::WORTH_IT) {
            $best = $current;
        }

        return array_map(static fn (int $slot): array => [
            'label' => self::label($band, $slot),
            'networks' => count(array_filter(
                $others,
                static fn (Network $network): bool => self::slot($band, (int) $network->channel) === $slot,
            )),
            'load' => round($loads[$slot], 2),
            'current' => $slot === $current,
            'best' => $slot === $best,
        ], $slots);
    }

    /** @param list<Channel> $channels */
    private static function advice(Band $band, array $channels): string
    {
        $best = $current = null;

        foreach ($channels as $channel) {
            $best = $channel['best'] ? $channel : $best;
            $current = $channel['current'] ? $channel : $current;
        }

        if ($best === null) {
            return sprintf('Nothing heard on %s GHz. The adapter may not support it.', $band->value);
        }

        $block = str_contains($best['label'], '–');
        $name = ($block ? 'Channels ' : 'Channel ') . $best['label'];
        $verb = $block ? 'are' : 'is';

        return match (true) {
            $best['current'] => sprintf('Stay on %s. No other choice is clearly freer.', lcfirst($name)),
            $current !== null => sprintf('%s %s freer than %s, where you are.', $name, $verb, $current['label']),
            default => sprintf('%s %s the least busy.', $name, $verb),
        };
    }

    /** @return list<string> */
    private function notes(): array
    {
        $notes = [];
        $silent = count(array_filter($this->networks, static fn (Network $network): bool => $network->signal === null));

        if (!$this->fresh) {
            $notes[] = 'The system did not look for networks again, so this list may be minutes old.'
                . ' On Linux, run the scanner with sudo.';
        }

        // An empty name is a network that hides itself; a name that is hidden and not empty was hidden by macOS.
        if (array_filter($this->networks, static fn (Network $n): bool => $n->ssidHidden && $n->ssid !== '') !== []) {
            $notes[] = 'macOS hides the names of the networks. Other radios of your own router or mesh look like'
                . ' neighbours here, so the advice may be off.';
        }

        if ($silent > 0) {
            $notes[] = sprintf(
                'Without a signal reading: %d of %d. They count as medium.',
                $silent,
                count($this->networks),
            );
        }

        return $notes;
    }

    /** The connected network, and every other radio with its name: the router's second band, or a mesh. */
    private function isOwn(Network $network): bool
    {
        return $network->connected
            || ($this->connected !== null
                && !$this->connected->ssidHidden
                && $this->connected->ssid !== ''
                && $network->ssid === $this->connected->ssid);
    }

    /** The channel itself on 2.4 GHz, the first channel of its block on 5 GHz, if it is in one. */
    private static function slot(Band $band, int $channel): int
    {
        if ($band === Band::GHz2_4) {
            return $channel;
        }

        foreach (self::BLOCKS as [$from, $to]) {
            if ($channel >= $from && $channel <= $to) {
                return $from;
            }
        }

        return $channel;
    }

    private static function label(Band $band, int $slot): string
    {
        return $band === Band::GHz5 && in_array($slot, array_column(self::BLOCKS, 0), true)
            ? sprintf('%d–%d', $slot, $slot + 12)
            : (string) $slot;
    }

    /** 1 on the same channel; on 2.4 GHz falling to 0 five channels away. */
    private static function overlap(Band $band, int $one, int $other): float
    {
        return $band === Band::GHz2_4 ? max(0.0, 1 - abs($one - $other) / 5) : (float) ($one === $other);
    }

    private static function weight(Network $network): float
    {
        return $network->signal === null ? self::UNKNOWN : max(0.05, $network->signal->quality / 100);
    }
}
