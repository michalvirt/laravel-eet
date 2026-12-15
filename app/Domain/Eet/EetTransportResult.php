<?php

declare(strict_types=1);

namespace App\Domain\Eet;

final class EetTransportResult
{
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
    ) {}
}
