<?php

declare(strict_types=1);

namespace App\Domain\Accounting;

use DOMDocument;

class XsdValidator
{
    /**
     * @return string|null The first problem, or null when the document is valid.
     */
    public function failure(string $xml, string $schema): ?string
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $document = new DOMDocument;
        $valid = $document->loadXML($xml, LIBXML_NONET) && $document->schemaValidate($schema);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $valid ? null : trim($errors[0]->message ?? 'Dokument nelze načíst.');
    }
}
