<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Accounting\ExportFormat;
use App\Domain\Accounting\MoneyS3XmlExporter;
use App\Domain\Accounting\PohodaXmlExporter;
use App\Domain\Accounting\XsdValidator;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\SampleExportDocuments;
use Tests\TestCase;

/**
 * The golden files in tests/Fixtures/exports are what an accountant would
 * import. A change to them must be deliberate.
 */
class AccountingExporterTest extends TestCase
{
    use SampleExportDocuments;

    #[TestWith(['money-s3', ExportFormat::MoneyS3])]
    #[TestWith(['pohoda', ExportFormat::Pohoda])]
    public function test_output_matches_the_golden_file_and_the_vendor_schema(string $name, ExportFormat $format): void
    {
        $xml = $this->export($format);

        $this->assertStringEqualsFile(base_path("tests/Fixtures/exports/{$name}.xml"), $xml);
        $this->assertNull((new XsdValidator)->failure($xml, $format->schema()));
    }

    /**
     * Guards against a schema that would accept anything inside the envelope.
     */
    #[TestWith([ExportFormat::MoneyS3, '<SouhrnDPH>', '<SouhrnDPH><Zaklad>1</Zaklad>'])]
    #[TestWith([ExportFormat::Pohoda, '<typ:priceNone>', '<typ:unknown>1</typ:unknown><typ:priceNone>'])]
    public function test_vendor_schema_rejects_an_unknown_element(ExportFormat $format, string $search, string $replace): void
    {
        $broken = str_replace($search, $replace, $this->export($format));

        $this->assertNotNull((new XsdValidator)->failure($broken, $format->schema()));
    }

    private function export(ExportFormat $format): string
    {
        return match ($format) {
            ExportFormat::MoneyS3 => (new MoneyS3XmlExporter)->export($this->sampleDocuments(), '00000019'),
            ExportFormat::Pohoda => (new PohodaXmlExporter)->export($this->sampleDocuments(), '00000019', '00000000-0000-7000-8000-000000000001'),
        };
    }
}
