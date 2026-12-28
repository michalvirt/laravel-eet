<?php

declare(strict_types=1);

namespace App\Domain\Eet;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Turns the server's SOAP answer into a result. Confirmations are signed and
 * verified; error answers are unsigned by specification.
 */
final class EetResponseReader
{
    private const SOAP = 'http://schemas.xmlsoap.org/soap/envelope/';

    private const POK = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}-[0-9a-f]{2}$/i';

    public function __construct(private readonly EetResponseVerifier $verifier) {}

    public function read(string $xml, string $messageUuid, int $httpStatus, int $durationMs, ?string $globalTransactionId = null): EetTransportResult
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $xml !== '' && $document->loadXML($xml, LIBXML_NONET) && $document->doctype === null;
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $serverTime = null;
        $result = function (string $outcome, ?string $message, ?string $code = null, ?string $pok = null, bool $signed = false, bool $test = false, array $warnings = []) use ($xml, $httpStatus, $durationMs, $globalTransactionId, &$serverTime): EetTransportResult {
            return new EetTransportResult(
                $outcome, $xml, $code, $pok, $signed, $test, $httpStatus, $durationMs, $message, $warnings, $globalTransactionId, $serverTime,
            );
        };

        if (! $loaded) {
            return $result('invalid_response', 'Server nevrátil platnou odpověď (HTTP '.$httpStatus.').');
        }

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('s', self::SOAP);
        $xpath->registerNamespace('e', EetMessageBuilder::NS);

        $fault = $xpath->query('/s:Envelope/s:Body/s:Fault/faultstring')->item(0);
        if ($fault !== null) {
            return $result('invalid_response', mb_substr(trim($fault->textContent), 0, 500));
        }

        $answers = $xpath->query('/s:Envelope/s:Body/e:Odpoved');
        $answer = $answers->item(0);
        if ($answers->length !== 1 || ! $answer instanceof DOMElement) {
            return $result('invalid_response', 'Server nevrátil odpověď EET (HTTP '.$httpStatus.').');
        }

        $warnings = [];
        foreach ($xpath->query('e:Varovani', $answer) as $warning) {
            $warnings[] = [
                'code' => mb_substr($warning->getAttribute('kod_varov'), 0, 3),
                'message' => mb_substr(trim($warning->textContent), 0, 100),
            ];
        }

        $header = $xpath->query('e:Hlavicka', $answer)->item(0);
        $uuid = $header instanceof DOMElement ? $header->getAttribute('uuid_zpravy') : '';
        if ($header instanceof DOMElement) {
            $given = $header->getAttribute('dat_prij') ?: $header->getAttribute('dat_odmit');
            $serverTime = preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(Z|[+-]\d\d:\d\d)$/', $given) === 1 ? $given : null;
        }
        if ($uuid !== '' && strcasecmp($uuid, $messageUuid) !== 0) {
            return $result('invalid_response', 'Odpověď patří k jiné zprávě.', warnings: $warnings);
        }

        $error = $xpath->query('e:Chyba', $answer)->item(0);
        if ($error instanceof DOMElement) {
            $code = mb_substr($error->getAttribute('kod'), 0, 4);
            $test = in_array($error->getAttribute('test'), ['true', '1'], true);

            return $result($code === '0' ? 'verification_ok' : 'error', mb_substr(trim($error->textContent), 0, 500), $code, test: $test, warnings: $warnings);
        }

        $confirmation = $xpath->query('e:Potvrzeni', $answer)->item(0);
        if (! $confirmation instanceof DOMElement || $uuid === '') {
            return $result('invalid_response', 'Odpověď neobsahuje potvrzení ani chybu.', warnings: $warnings);
        }

        $pok = $confirmation->getAttribute('pok');
        if (preg_match(self::POK, $pok) !== 1) {
            return $result('invalid_response', 'Potvrzovací kód nemá platný tvar.', warnings: $warnings);
        }
        $test = in_array($confirmation->getAttribute('test'), ['true', '1'], true) || str_ends_with(strtolower($pok), '-ff');
        $failure = $this->verifier->failure($xml);

        return $result('confirmed', $failure, pok: $pok, signed: $failure === null, test: $test, warnings: $warnings);
    }
}
