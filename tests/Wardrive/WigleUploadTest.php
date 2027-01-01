<?php

declare(strict_types=1);

namespace Sanchescom\WiFi\Test\Wardrive;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Sanchescom\WiFi\Exception\InvalidArgument;
use Sanchescom\WiFi\Wardrive\WigleUpload;

final class WigleUploadTest extends TestCase
{
    private const CSV = "WigleWifi-1.6,appRelease=1,model=php-wifi,release=1\nMAC,SSID\n02:00:00:00:00:01,Cafe\n";

    /** @return array<string, array{string, string, string}> */
    public static function slips(): array
    {
        return [
            'a recording' => ['{"boot":"x"}' . "\n\n", 'name:token', 'not a file made with --wigle'],
            'no networks' => ["WigleWifi-1.6,appRelease=1,model=php-wifi,release=1\nMAC,SSID\n", 'name:token', 'no networks in it'],
            'another program' => [str_replace('php-wifi', 'Pixel', self::CSV), 'name:token', 'not a file made with'],
            'only the token' => [self::CSV, 'token', '<API Name>:<API Token>'],
            'two lines' => [self::CSV, "name:token\nname:token", '<API Name>:<API Token>'],
        ];
    }

    #[Test]
    #[DataProvider('slips')]
    public function a_slip_is_caught_before_anything_is_sent(string $csv, string $credentials, string $message): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage($message);

        // An address that would fail with another exception if it were tried.
        WigleUpload::send($csv, $credentials, 'http://127.0.0.1:1/');
    }

    #[Test]
    public function no_answer_is_an_error(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('did not answer');

        WigleUpload::send(self::CSV, 'name:token', 'http://127.0.0.1:1/');
    }

    #[Test]
    public function the_number_of_the_upload_is_returned(): void
    {
        $this->assertSame('20270101-00001', WigleUpload::outcome(
            'HTTP/1.1 200 OK',
            '{"success":true,"results":{"transids":[{"file":"wardrive.csv","size":9,"transId":"20270101-00001"}]}}',
        ));
    }

    /** @return array<string, array{string, string, string}> */
    public static function refusals(): array
    {
        return [
            'wrong token' => ['HTTP/1.1 401 Unauthorized', '', 'does not accept this API name and token'],
            'too many' => ['HTTP/1.1 429 x', '{"success":false,"message":"too\u001b many"}', '(HTTP 429): too? many'],
            'refused with 200' => ['HTTP/1.1 200 OK', '{"success":false}', 'did not take the file (HTTP 200).'],
            'a login page' => ['HTTP/1.1 200 OK', '<html>', 'did not take the file (HTTP 200).'],
            'sent elsewhere' => ['HTTP/1.1 302 Found', '{"success":true}', 'did not take the file (HTTP 302).'],
        ];
    }

    #[Test]
    #[DataProvider('refusals')]
    public function everything_else_is_an_error(string $status, string $body, string $message): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);

        WigleUpload::outcome($status, $body);
    }
}
