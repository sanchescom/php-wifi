<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Scanner;

use Sanchescom\WiFi\Cli\LocalPage;
use Sanchescom\WiFi\Provision\Response;
use Sanchescom\WiFi\WiFi;
use Throwable;

/** What `wifi scanner` serves: the page, and the scan it asks for again and again. */
final readonly class ScannerPage
{
    public function __construct(private WiFi $wifi)
    {
    }

    /** @param mixed $heard what the page remembers of its last scans, {@see Survey::of()} */
    public function handle(string $host, string $path, mixed $heard = null): Response
    {
        if (!LocalPage::isLocal($host)) {
            return Response::json(['error' => 'Wrong host.'], 403);
        }

        return match ($path) {
            '/' => Response::html((string) file_get_contents(dirname(__DIR__, 2) . '/templates/scanner.html')),
            '/scan' => $this->scan(is_array($heard) ? $heard : []),
            default => Response::json(['error' => 'Not found.'], 404),
        };
    }

    /** @param array<array-key, mixed> $earlier */
    private function scan(array $earlier): Response
    {
        try {
            $fresh = $this->wifi->rescan();

            return Response::json(Survey::of($this->wifi->scan(), $fresh, $earlier)->toArray());
        } catch (Throwable $exception) {
            return Response::json(['error' => $exception->getMessage()], 500);
        }
    }
}
