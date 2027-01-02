<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Wardrive;

use RuntimeException;
use Sanchescom\WiFi\Exception\InvalidArgument;

/** Hands a file made by {@see WigleCsv} to wigle.net, for everyone to see. */
final class WigleUpload
{
    private const URL = 'https://api.wigle.net/api/v2/file/upload';
    /** What wigle.net takes at most. */
    private const MAX_BYTES = 180 * 1024 * 1024;

    /**
     * @param string $credentials the "API Name" and the "API Token" of wigle.net/account, with a colon between them
     * @return string what wigle.net calls this upload
     *
     * @throws InvalidArgument when the file or the credentials cannot be right; nothing was sent
     * @throws RuntimeException when wigle.net cannot be reached or refuses
     */
    public static function send(string $csv, string $credentials, string $url = self::URL): string
    {
        // Not just any file: a recording, the token itself, or what another program saved with nothing left out.
        if (preg_match('/^WigleWifi-1\.6,[^\n]*,model=php-wifi,[^\n]*\n[^\n]+\n[^\n]/', $csv) !== 1) {
            throw new InvalidArgument('This is not a file made with --wigle, or it has no networks in it.');
        }

        if (strlen($csv) > self::MAX_BYTES) {
            throw new InvalidArgument('The file is larger than the 180 MiB wigle.net takes.');
        }

        if (preg_match('/^[^:\s]+:[^:\s]+$/D', $credentials) !== 1) {
            throw new InvalidArgument('The token file must hold <API Name>:<API Token> from wigle.net/account.');
        }

        // ponytail: the whole file in memory, twice. Making it took more than that; stream it if that changes.
        $boundary = bin2hex(random_bytes(16));
        $stream = @fopen($url, 'r', false, stream_context_create(['http' => [
            'method' => 'POST',
            'header' => [
                'Authorization: Basic ' . base64_encode($credentials),
                'Content-Type: multipart/form-data; boundary=' . $boundary,
                'Accept: application/json',
                'User-Agent: wifi-wardrive',
            ],
            'content' => "--$boundary\r\n"
                . "Content-Disposition: form-data; name=\"file\"; filename=\"wardrive.csv\"\r\n"
                . "Content-Type: text/csv\r\n\r\n$csv\r\n--$boundary--\r\n",
            'timeout' => 120,
            'ignore_errors' => true,
            'follow_location' => 0, // the token is for wigle.net alone
        ]]));

        if ($stream === false) {
            throw new RuntimeException('wigle.net did not answer.');
        }

        $body = stream_get_contents($stream);
        $headers = stream_get_meta_data($stream)['wrapper_data'] ?? null;
        fclose($stream);

        return self::outcome(is_array($headers) && is_string($headers[0] ?? null) ? $headers[0] : '', (string) $body);
    }

    /** @throws RuntimeException unless wigle.net says that it has the file */
    public static function outcome(string $statusLine, string $body): string
    {
        $status = (int) (explode(' ', $statusLine)[1] ?? 0);
        $answer = json_decode($body, true);
        $answer = is_array($answer) ? $answer : [];

        if ($status === 401) {
            throw new RuntimeException('wigle.net does not accept this API name and token.');
        }

        if ($status !== 200 || ($answer['success'] ?? null) !== true) {
            $message = is_string($answer['message'] ?? null) ? ': ' . self::printable($answer['message']) : '.';

            throw new RuntimeException(sprintf('wigle.net did not take the file (HTTP %d)%s', $status, $message));
        }

        $results = is_array($answer['results'] ?? null) ? $answer['results'] : [];
        $ids = is_array($results['transids'] ?? null) ? $results['transids'] : [];
        $first = is_array($ids[0] ?? null) ? $ids[0] : [];

        return is_string($first['transId'] ?? null) ? self::printable($first['transId']) : 'without a number';
    }

    private static function printable(string $text): string
    {
        return preg_replace('/[^\x20-\x7e]/', '?', substr($text, 0, 200)) ?? '';
    }
}
