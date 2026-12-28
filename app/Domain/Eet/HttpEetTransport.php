<?php

declare(strict_types=1);

namespace App\Domain\Eet;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

final class HttpEetTransport implements EetTransport
{
    public function __construct(private readonly EetResponseReader $reader) {}

    public function send(string $signedXml, string $endpoint): EetTransportResult
    {
        $started = hrtime(true);

        try {
            $response = Http::withOptions([
                'verify' => config('eet.ca_bundle') ?: (bool) config('eet.verify_tls'),
                'timeout' => (int) config('eet.timeout_seconds'),
                'connect_timeout' => (int) config('eet.timeout_seconds'),
                'allow_redirects' => false,
            ])->withHeaders([
                'Content-Type' => 'text/xml; charset=utf-8',
                'SOAPAction' => 'http://fs.gov.cz/eet/OdeslaniTrzby',
            ])->send('POST', $endpoint, ['body' => $signedXml]);
        } catch (ConnectionException $exception) {
            return $this->failed('timeout', $exception, $started);
        } catch (Throwable $exception) {
            return $this->failed('network', $exception, $started);
        }

        preg_match('/uuid_zpravy="([^"]+)"/', $signedXml, $uuid);

        return $this->reader->read(
            $response->body(),
            $uuid[1] ?? '',
            $response->status(),
            $this->elapsed($started),
            mb_substr($response->header('X-Global-Transaction-Id'), 0, 64) ?: null,
        );
    }

    private function failed(string $outcome, Throwable $exception, int $started): EetTransportResult
    {
        $message = trim(preg_replace('/\s+/', ' ', $exception->getMessage()) ?? '');

        return new EetTransportResult($outcome, null, null, null, false, false, null, $this->elapsed($started), mb_substr($message !== '' ? $message : $exception::class, 0, 500));
    }

    private function elapsed(int $started): int
    {
        return (int) ((hrtime(true) - $started) / 1_000_000);
    }
}
