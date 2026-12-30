<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Heatmap;

use Sanchescom\WiFi\Provision\Response;
use Sanchescom\WiFi\WiFi;
use Throwable;

/**
 * What `wifi heatmap` serves: the page, and the signal it asks for. The floor
 * plan and the readings never leave the browser.
 */
final readonly class HeatmapPage
{
    public function __construct(private WiFi $wifi)
    {
    }

    public function handle(string $host, string $path): Response
    {
        // Only this computer's own browser, under this name: a web page elsewhere that points a
        // domain of its own at 127.0.0.1 could otherwise read the signal.
        if (preg_match('/^(127\.0\.0\.1|localhost)(:\d+)?$/', $host) !== 1) {
            return Response::json(['error' => 'Wrong host.'], 403);
        }

        return match ($path) {
            '/' => Response::html((string) file_get_contents(dirname(__DIR__, 2) . '/templates/heatmap.html')),
            '/signal' => $this->signal(),
            default => Response::json(['error' => 'Not found.'], 404),
        };
    }

    private function signal(): Response
    {
        try {
            $link = $this->wifi->link();
        } catch (Throwable $exception) {
            return Response::json(['error' => $exception->getMessage()], 500);
        }

        return $link === null
            ? Response::json(['error' => 'This computer is not connected to Wi-Fi.'], 503)
            : Response::json([
                'dbm' => $link->signal->dbm,
                'band' => $link->band?->value,
                'channel' => $link->channel,
            ]);
    }
}
