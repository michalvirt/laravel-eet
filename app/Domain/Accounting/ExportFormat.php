<?php

declare(strict_types=1);

namespace App\Domain\Accounting;

enum ExportFormat: string
{
    case MoneyS3 = 'money_s3';
    case Pohoda = 'pohoda';

    public function label(): string
    {
        return match ($this) {
            self::MoneyS3 => 'Money S3',
            self::Pohoda => 'Pohoda',
        };
    }

    public function schema(): string
    {
        return resource_path(match ($this) {
            self::MoneyS3 => 'schemas/money-s3/_Document.xsd',
            self::Pohoda => 'schemas/pohoda/data.xsd',
        });
    }
}
