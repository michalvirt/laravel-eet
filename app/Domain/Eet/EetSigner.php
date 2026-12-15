<?php

declare(strict_types=1);

namespace App\Domain\Eet;

use DOMDocument;
use DOMElement;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;
use RuntimeException;

final class EetSigner
{
    private const SOAP = 'http://schemas.xmlsoap.org/soap/envelope/';

    private const WSSE = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd';

    private const WSU = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-utility-1.0.xsd';

    private const X509 = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-x509-token-profile-1.0#X509v3';

    private const BASE64 = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-soap-message-security-1.0#Base64Binary';

    public function sign(string $messageXml, string $certificatePem, string $privateKeyPem): string
    {
        $envelope = new DOMDocument('1.0', 'UTF-8');
        $envelope->formatOutput = false;
        $root = $envelope->createElementNS(self::SOAP, 'soap:Envelope');
        $envelope->appendChild($root);
        $header = $envelope->createElementNS(self::SOAP, 'soap:Header');
        $body = $envelope->createElementNS(self::SOAP, 'soap:Body');
        $root->appendChild($header);
        $root->appendChild($body);
        $body->setAttributeNS(self::WSU, 'wsu:Id', 'Body');
        $body->appendChild($this->importMessage($envelope, $messageXml));

        $security = $envelope->createElementNS(self::WSSE, 'wsse:Security');
        $security->setAttributeNS(self::SOAP, 'soap:mustUnderstand', '1');
        $header->appendChild($security);

        $tokenId = 'Cert'.bin2hex(random_bytes(8));
        $token = $envelope->createElementNS(self::WSSE, 'wsse:BinarySecurityToken', $this->certificateBody($certificatePem));
        $token->setAttribute('EncodingType', self::BASE64);
        $token->setAttribute('ValueType', self::X509);
        $token->setAttributeNS(self::WSU, 'wsu:Id', $tokenId);
        $security->appendChild($token);

        $signature = new XMLSecurityDSig('ds');
        $signature->setCanonicalMethod(XMLSecurityDSig::EXC_C14N);
        $signature->addReference($body, XMLSecurityDSig::SHA256, [XMLSecurityDSig::EXC_C14N], [
            'overwrite' => false,
            'prefix' => 'wsu',
            'prefix_ns' => self::WSU,
            'id_name' => 'Id',
        ]);

        $key = new XMLSecurityKey(XMLSecurityKey::RSA_SHA256, ['type' => 'private']);
        $key->loadKey($privateKeyPem, false);
        $signature->sign($key, $security);
        $this->attachTokenReference($signature->sigNode, $tokenId);

        $signed = $envelope->saveXML($envelope->documentElement);
        if ($signed === false) {
            throw new RuntimeException('Podepsanou zprávu se nepodařilo uložit.');
        }

        return $signed;
    }

    public function verify(string $signedXml, string $certificatePem): bool
    {
        $document = new DOMDocument;
        if (! $document->loadXML($signedXml, LIBXML_NONET)) {
            return false;
        }

        $signature = new XMLSecurityDSig;
        $signature->idKeys = ['wsu:Id'];
        $signature->idNS = ['wsu' => self::WSU];
        $node = $signature->locateSignature($document);
        if ($node === null) {
            return false;
        }

        $signature->canonicalizeSignedInfo();
        try {
            if (! $signature->validateReference()) {
                return false;
            }
        } catch (\Throwable) {
            return false;
        }

        $key = $signature->locateKey();
        if ($key === null) {
            return false;
        }
        $key->loadKey($certificatePem, false, true);

        return $signature->verify($key) === 1;
    }

    private function importMessage(DOMDocument $envelope, string $messageXml): DOMElement
    {
        $document = new DOMDocument;
        if (! $document->loadXML($messageXml, LIBXML_NONET) || ! $document->documentElement instanceof DOMElement) {
            throw new RuntimeException('Datovou zprávu se nepodařilo vložit do SOAP.');
        }

        $imported = $envelope->importNode($document->documentElement, true);
        if (! $imported instanceof DOMElement) {
            throw new RuntimeException('Datovou zprávu se nepodařilo vložit do SOAP.');
        }

        return $imported;
    }

    private function certificateBody(string $certificatePem): string
    {
        $body = preg_replace('/-----BEGIN CERTIFICATE-----|-----END CERTIFICATE-----|\s+/', '', $certificatePem) ?? '';
        if ($body === '') {
            throw new RuntimeException('Certifikát pro podpis nemá platný tvar.');
        }

        return $body;
    }

    private function attachTokenReference(?DOMElement $signature, string $tokenId): void
    {
        if (! $signature instanceof DOMElement || ! $signature->ownerDocument instanceof DOMDocument) {
            throw new RuntimeException('Podpis se nepodařilo vložit do hlavičky SOAP.');
        }

        $document = $signature->ownerDocument;
        $keyInfo = $document->createElementNS(XMLSecurityDSig::XMLDSIGNS, 'ds:KeyInfo');
        $reference = $document->createElementNS(self::WSSE, 'wsse:SecurityTokenReference');
        $pointer = $document->createElementNS(self::WSSE, 'wsse:Reference');
        $pointer->setAttribute('URI', '#'.$tokenId);
        $pointer->setAttribute('ValueType', self::X509);
        $reference->appendChild($pointer);
        $keyInfo->appendChild($reference);
        $signature->appendChild($keyInfo);
    }
}
