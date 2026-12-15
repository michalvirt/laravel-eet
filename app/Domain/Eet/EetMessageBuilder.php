<?php

declare(strict_types=1);

namespace App\Domain\Eet;

use DOMDocument;
use InvalidArgumentException;

final class EetMessageBuilder
{
    public const NS = 'http://fs.gov.cz/eet/schema/v4';

    /**
     * @param  array{uuid: string, sent_at: string, first_send: bool, verification: bool, eic: string, unit: string, register: string, receipt_number: string, sale_at: string, amount: string}  $data
     */
    public function build(array $data): string
    {
        $uuid = EetFields::ascii($data['uuid']);
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $uuid)) {
            throw new InvalidArgumentException('uuid_zpravy musí být UUID verze 4.');
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = false;
        $root = $document->createElementNS(self::NS, 'Trzba');
        $document->appendChild($root);

        $header = $document->createElementNS(self::NS, 'Hlavicka');
        $header->setAttribute('uuid_zpravy', $uuid);
        $header->setAttribute('dat_odesl', EetFields::ascii($data['sent_at']));
        $header->setAttribute('prvni_zaslani', $data['first_send'] ? 'true' : 'false');
        $header->setAttribute('overeni', $data['verification'] ? 'true' : 'false');
        $root->appendChild($header);

        $body = $document->createElementNS(self::NS, 'Data');
        $body->setAttribute('eic_popl', EetFields::eic($data['eic']));
        $body->setAttribute('id_jednotky', EetFields::unit($data['unit']));
        $body->setAttribute('id_pokl', EetFields::register($data['register']));
        $body->setAttribute('porad_cis', EetFields::receiptNumber($data['receipt_number']));
        $body->setAttribute('dat_trzby', EetFields::ascii($data['sale_at']));
        $body->setAttribute('celk_trzba', EetFields::amount($data['amount']));
        $root->appendChild($body);

        $xml = $document->saveXML();
        if ($xml === false || strlen($xml) > 12000) {
            throw new InvalidArgumentException('Datová zpráva EET je neplatná nebo přesahuje 12 kB.');
        }

        $this->assertSchema($xml);

        return $xml;
    }

    public function assertSchema(string $xml): void
    {
        $schema = resource_path('eet/EETXMLSchema.xsd');
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($xml, LIBXML_NONET);
        $valid = $loaded && $document->schemaValidate($schema);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $valid) {
            throw new InvalidArgumentException('Datová zpráva nevyhovuje schématu EET.');
        }
    }
}
