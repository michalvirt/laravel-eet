<?php

declare(strict_types=1);

namespace App\Domain\Eet;

/**
 * Outcome of one call. `outcome` is what the server or the network did; whether a
 * confirmation can be trusted is carried separately in `signatureValid`.
 */
final class EetTransportResult
{
    /**
     * @param  list<array{code: string, message: string}>  $warnings
     */
    public function __construct(
        public readonly string $outcome,
        public readonly ?string $body,
        public readonly ?string $errorCode,
        public readonly ?string $pok,
        public readonly bool $signatureValid,
        public readonly bool $testFlag,
        public readonly ?int $httpStatus,
        public readonly int $durationMs,
        public readonly ?string $message = null,
        public readonly array $warnings = [],
        public readonly ?string $globalTransactionId = null,
        public readonly ?string $serverTime = null,
    ) {}
}
