<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Wardrive;

use Generator;
use Sanchescom\WiFi\Exception\InvalidArgument;

/** The file `wifi wardrive record` appends to: a line of JSON per scan. */
final class Recording
{
    /** Scans between two flushes to the card. At one scan in two seconds, a power cut costs eight seconds. */
    private const FLUSH_EVERY = 4;

    /** @var resource */
    private $handle;
    private int $written = 0;

    /** @throws InvalidArgument when the file cannot be written */
    public function __construct(string $file)
    {
        $handle = @fopen($file, 'ab');

        if ($handle === false) {
            throw new InvalidArgument(sprintf('Cannot write to "%s".', $file));
        }

        $this->handle = $handle;

        // A power cut may have left half a line, which would spoil the first new one as well.
        fwrite($this->handle, (int) (fstat($handle)['size'] ?? 0) > 0 ? "\n" : '');
    }

    /** @throws InvalidArgument when the card is full or gone */
    public function add(Scan $scan): void
    {
        $line = $scan->toJson() . "\n";

        if (@fwrite($this->handle, $line) !== strlen($line) || !fflush($this->handle)) {
            throw new InvalidArgument('The recording cannot be written any more; is the disk full?');
        }

        if (++$this->written % self::FLUSH_EVERY === 0) {
            fsync($this->handle);
        }
    }

    /**
     * @return Generator<int, Scan>
     *
     * @throws InvalidArgument when the file cannot be read
     */
    public static function read(string $file): Generator
    {
        $handle = @fopen($file, 'rb');

        if ($handle === false) {
            throw new InvalidArgument(sprintf('Cannot read "%s".', $file));
        }

        while (($line = fgets($handle)) !== false) {
            $scan = Scan::fromJson($line);

            if ($scan !== null) {
                yield $scan;
            }
        }

        fclose($handle);
    }
}
