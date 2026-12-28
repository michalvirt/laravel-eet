<?php

declare(strict_types=1);

namespace App\Domain\Eet;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Exception;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;
use RuntimeException;
use Throwable;

/**
 * Checks that a confirmation was signed by the tax administrator: the signature
 * covers exactly the SOAP Body that is read, and the certificate chains to the
 * configured authority. The system trust store is deliberately not consulted.
 */
final class EetResponseVerifier
{
    private const SOAP = 'http://schemas.xmlsoap.org/soap/envelope/';

    private const WSSE = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd';

    private const WSU = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-utility-1.0.xsd';

    private const CANONICAL = [
        'http://www.w3.org/2001/10/xml-exc-c14n#',
        'http://www.w3.org/TR/2001/REC-xml-c14n-20010315',
    ];

    private const SIGNATURES = [
        XMLSecurityKey::RSA_SHA256,
        XMLSecurityKey::RSA_SHA384,
        XMLSecurityKey::RSA_SHA512,
    ];

    private const DIGESTS = [
        XMLSecurityDSig::SHA256,
        XMLSecurityDSig::SHA384,
        XMLSecurityDSig::SHA512,
    ];

    /**
     * @return string|null Reason of the failure, null when the signature is trusted.
     */
    public function failure(string $xml): ?string
    {
        try {
            $this->verify($xml);
        } catch (RuntimeException $exception) {
            return $exception->getMessage();
        } catch (Throwable) {
            return 'Podpis odpovědi se nepodařilo zpracovat.';
        }

        return null;
    }

    private function verify(string $xml): void
    {
        $authorities = $this->authorities();

        $document = new DOMDocument;
        if (! $document->loadXML($xml, LIBXML_NONET) || $document->doctype !== null) {
            throw new RuntimeException('Odpověď není platné XML.');
        }

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('s', self::SOAP);
        $xpath->registerNamespace('ds', XMLSecurityDSig::XMLDSIGNS);
        $xpath->registerNamespace('wsse', self::WSSE);

        $signatures = $xpath->query('//ds:Signature');
        $bodies = $xpath->query('/s:Envelope/s:Body');
        if ($signatures->length !== 1 || $bodies->length !== 1
            || $xpath->query('/s:Envelope/s:Header//ds:Signature')->length !== 1) {
            throw new RuntimeException('Odpověď nemá právě jeden podpis v hlavičce SOAP.');
        }

        $this->assertSignedInfo($xpath, $bodies->item(0));

        $signature = new XMLSecurityDSig;
        $signature->idKeys = ['wsu:Id', 'Id'];
        $signature->idNS = ['wsu' => self::WSU];
        if ($signature->locateSignature($document) === null) {
            throw new RuntimeException('Podpis odpovědi se nenašel.');
        }
        $signature->canonicalizeSignedInfo();
        try {
            $referenced = $signature->validateReference();
        } catch (Exception) {
            $referenced = false;
        }
        if (! $referenced) {
            throw new RuntimeException('Obsah odpovědi neodpovídá podpisu.');
        }

        $certificate = $this->signingCertificate($xpath);
        $key = $signature->locateKey();
        if ($key === null) {
            throw new RuntimeException('V odpovědi chybí algoritmus podpisu.');
        }
        $key->loadKey($certificate, false, true);
        if ($signature->verify($key) !== 1) {
            throw new RuntimeException('Podpis odpovědi nesouhlasí.');
        }

        $this->assertSigner($certificate);
        $this->assertChain($certificate, $authorities);
    }

    /**
     * Rejects signatures that cover something other than the Body being read.
     */
    private function assertSignedInfo(DOMXPath $xpath, DOMElement $body): void
    {
        $references = $xpath->query('//ds:Signature/ds:SignedInfo/ds:Reference');
        if ($references->length !== 1) {
            throw new RuntimeException('Podpis odpovědi má neočekávaný počet odkazů.');
        }

        $id = $body->getAttributeNS(self::WSU, 'Id') ?: $body->getAttribute('Id');
        if ($id === '' || $references->item(0)->getAttribute('URI') !== '#'.$id) {
            throw new RuntimeException('Podpis odpovědi se nevztahuje na její tělo.');
        }
        foreach ($xpath->query('//*') as $element) {
            if ($element !== $body && ($element->getAttributeNS(self::WSU, 'Id') === $id || $element->getAttribute('Id') === $id)) {
                throw new RuntimeException('Odpověď obsahuje zdvojený identifikátor.');
            }
        }

        $allowed = [
            '//ds:Signature/ds:SignedInfo/ds:CanonicalizationMethod' => self::CANONICAL,
            '//ds:Signature/ds:SignedInfo/ds:SignatureMethod' => self::SIGNATURES,
            '//ds:Signature/ds:SignedInfo/ds:Reference/ds:DigestMethod' => self::DIGESTS,
            '//ds:Signature/ds:SignedInfo/ds:Reference/ds:Transforms/ds:Transform' => self::CANONICAL,
        ];
        foreach ($allowed as $query => $algorithms) {
            foreach ($xpath->query($query) as $element) {
                if (! in_array($element->getAttribute('Algorithm'), $algorithms, true)) {
                    throw new RuntimeException('Podpis odpovědi používá nepovolený algoritmus.');
                }
            }
        }
    }

    private function signingCertificate(DOMXPath $xpath): string
    {
        $tokens = $xpath->query('/s:Envelope/s:Header//wsse:BinarySecurityToken');
        if ($tokens->length === 0) {
            $tokens = $xpath->query('//ds:Signature/ds:KeyInfo/ds:X509Data/ds:X509Certificate');
        }
        if ($tokens->length !== 1) {
            throw new RuntimeException('V odpovědi chybí certifikát podpisu.');
        }

        $body = preg_replace('/\s+/', '', $tokens->item(0)->textContent) ?? '';

        return "-----BEGIN CERTIFICATE-----\n".chunk_split($body, 64, "\n")."-----END CERTIFICATE-----\n";
    }

    private function assertSigner(string $certificate): void
    {
        $parsed = openssl_x509_parse($certificate, false);
        $subject = $parsed['subject'] ?? [];
        $identifier = $subject['organizationIdentifier'] ?? $subject['2.5.4.97'] ?? null;

        if (($subject['commonName'] ?? null) !== config('eet.response_signer.common_name')
            || $identifier !== config('eet.response_signer.organization_identifier')) {
            throw new RuntimeException('Odpověď nepodepsal správce daně.');
        }
    }

    /**
     * @param  list<string>  $authorities
     */
    private function assertChain(string $certificate, array $authorities): void
    {
        $current = $certificate;
        for ($depth = 0; $depth < 5; $depth++) {
            $this->assertInValidity($current);
            $issuer = null;
            foreach ($authorities as $authority) {
                if ($this->signedBy($current, $authority) && $this->isAuthority($authority)) {
                    $issuer = $authority;
                    break;
                }
            }
            if ($issuer === null) {
                break;
            }
            if ($this->signedBy($issuer, $issuer)) {
                $this->assertInValidity($issuer);

                return;
            }
            $current = $issuer;
        }

        throw new RuntimeException('Certifikát podpisu nevydala důvěryhodná autorita.');
    }

    private function signedBy(string $certificate, string $authority): bool
    {
        $key = openssl_pkey_get_public($authority);

        return $key !== false && openssl_x509_verify($certificate, $key) === 1;
    }

    private function isAuthority(string $certificate): bool
    {
        $parsed = openssl_x509_parse($certificate);

        return str_contains((string) ($parsed['extensions']['basicConstraints'] ?? ''), 'CA:TRUE');
    }

    private function assertInValidity(string $certificate): void
    {
        $parsed = openssl_x509_parse($certificate);
        $now = now()->getTimestamp();
        if ($parsed === false || $parsed['validFrom_time_t'] > $now || $parsed['validTo_time_t'] < $now) {
            throw new RuntimeException('Certifikát v řetězu odpovědi není platný.');
        }
    }

    /**
     * @return list<string>
     */
    private function authorities(): array
    {
        $path = config('eet.response_ca_bundle');
        $content = is_string($path) && $path !== '' && is_file($path) ? (string) file_get_contents($path) : '';
        preg_match_all('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $content, $matches);
        if ($matches[0] === []) {
            throw new RuntimeException('Není nastavená certifikační autorita pro ověření odpovědi (EET_RESPONSE_CA_BUNDLE).');
        }

        return $matches[0];
    }
}
