<?php

declare(strict_types=1);

namespace App\Domain\Eet;

use DOMDocument;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class HttpEetTransport implements EetTransport
{
    public function send(string $signedXml, string $endpoint): EetTransportResult
    {
        $started = hrtime(true);

        try {
            $response = Http::withOptions([
                'verify' => config('eet.ca_bundle') ?: (bool) config('eet.verify_tls'),
                'timeout' => (int) config('eet.timeout_seconds'),
                'connect_timeout' => (int) config('eet.timeout_seconds'),
            ])->withHeaders([
                'Content-Type' => 'text/xml; charset=utf-8',
                'SOAPAction' => 'http://fs.gov.cz/eet/OdeslaniTrzby',
            ])->send('POST', $endpoint, ['body' => $signedXml]);
        } catch (ConnectionException $exception) {
            return new EetTransportResult('timeout', null, null, null, false, false, null, $this->elapsed($started), $this->safeMessage($exception));
        } catch (\Throwable $exception) {
            return new EetTransportResult('network', null, null, null, false, false, null, $this->elapsed($started), $this->safeMessage($exception));
        }

        $parsed = $this->parse($response->body());
        $message = $parsed['fault'] ?? ($response->successful() ? null : 'HTTP '.$response->status());

        return new EetTransportResult(
            outcome: $response->serverError() ? 'temporary_error' : ($parsed['pok'] ? 'confirmed' : 'permanent_error'),
            body: $response->body(),
            errorCode: $parsed['code'],
            pok: $parsed['pok'],
            signatureValid: true,
            testFlag: $parsed['test'],
            httpStatus: $response->status(),
            durationMs: $this->elapsed($started),
            message: $message,
        );
    }

    /**
     * @return array{pok: ?string, code: ?string, test: bool, fault: ?string}
     */
    private function parse(string $xml): array
    {
        $empty = ['pok' => null, 'code' => null, 'test' => false, 'fault' => null];
        $document = new DOMDocument;
        if ($xml === '' || ! $document->loadXML($xml, LIBXML_NONET)) {
            return $empty;
        }

        $pok = null;
        $code = null;
        $test = false;
        $fault = null;
        foreach ($document->getElementsByTagName('*') as $element) {
            if ($element->hasAttribute('pok')) {
                $pok = $element->getAttribute('pok');
            }
            if ($element->hasAttribute('kod')) {
                $code = $element->getAttribute('kod');
            }
            if ($element->getAttribute('test') === 'true' || $element->getAttribute('test') === '1') {
                $test = true;
            }
            $name = strtolower($element->localName);
            if (($name === 'faultstring' || $name === 'chyba') && trim($element->textContent) !== '') {
                $fault = trim($element->textContent);
            }
        }

        return [
            'pok' => $pok !== '' ? $pok : null,
            'code' => $code,
            'test' => $test,
            'fault' => $fault !== null ? mb_substr($fault, 0, 500) : null,
        ];
    }

    private function safeMessage(\Throwable $exception): string
    {
        $message = trim(preg_replace('/\s+/', ' ', $exception->getMessage()) ?? '');

        return mb_substr($message !== '' ? $message : $exception::class, 0, 500);
    }

    private function elapsed(int $started): int
    {
        return (int) ((hrtime(true) - $started) / 1_000_000);
    }
}
