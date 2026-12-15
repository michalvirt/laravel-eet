<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Documents\CreateDocumentAction;
use App\Domain\Pdf\DocumentPdfRenderer;
use App\Models\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsCompany;
use Tests\TestCase;

class PdfArchiveTest extends TestCase
{
    use BuildsCompany, RefreshDatabase;

    public function test_pdf_is_cached_when_archiving_is_disabled(): void
    {
        config(['pdf.archive' => false]);
        $document = $this->document();
        $binary = app(DocumentPdfRenderer::class)->render($document, false);

        $this->assertStringStartsWith('%PDF', $binary);
        $this->assertLessThan(400_000, strlen($binary));
        $this->assertStringStartsWith('cache/pdf/', $document->fresh()->pdf_path);
        $this->assertNotNull($document->fresh()->pdf_first_hash);
    }

    public function test_pdf_is_archived_when_enabled(): void
    {
        config(['pdf.archive' => true]);
        $document = $this->document();
        app(DocumentPdfRenderer::class)->render($document, false);

        $path = $document->fresh()->pdf_path;
        $this->assertStringContainsString('archive/', $path);
        $this->assertTrue(Storage::disk('local')->exists($path));
    }

    private function document(): Document
    {
        $built = $this->buildCompany(eet: false);

        return app(CreateDocumentAction::class)->execute($built['company'], $built['user'], [
            'idempotency_key' => 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee',
            'payment_method' => 'cash',
            'lines' => [[
                'name' => 'Káva',
                'quantity' => '1',
                'unit' => 'ks',
                'unit_price' => '80',
                'vat_rate' => '21',
            ]],
        ]);
    }
}
