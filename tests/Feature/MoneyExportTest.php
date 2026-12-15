<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Documents\CreateDocumentAction;
use App\Actions\Exports\CreateMoneyS3ExportAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\BuildsCompany;
use Tests\TestCase;

class MoneyExportTest extends TestCase
{
    use BuildsCompany, RefreshDatabase;

    public function test_sent_cash_receipt_is_marked_as_already_reported(): void
    {
        $built = $this->buildCompany();
        app(CreateDocumentAction::class)->execute($built['company'], $built['user'], [
            'idempotency_key' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
            'payment_method' => 'cash',
            'eet_device_id' => $built['device']->id,
            'lines' => [[
                'name' => 'Káva',
                'quantity' => '1',
                'unit' => 'ks',
                'unit_price' => '100',
                'vat_rate' => '21',
            ]],
        ]);

        $export = app(CreateMoneyS3ExportAction::class)->execute($built['company'], $built['user'], null, null);
        $xml = Storage::disk('local')->get($export->file_path);

        $this->assertStringContainsString('<EETOdesl>2</EETOdesl>', $xml);
        $this->assertStringContainsString('<PokDokl>', $xml);
        $this->assertStringNotContainsString('ZpusobUhr', $xml);
        $this->assertStringContainsString('<CertEET>', $xml);
    }

    public function test_unconfirmed_qr_document_is_left_out(): void
    {
        $built = $this->buildCompany();
        app(CreateDocumentAction::class)->execute($built['company'], $built['user'], [
            'idempotency_key' => 'dddddddd-dddd-4ddd-8ddd-dddddddddddd',
            'payment_method' => 'bank_transfer',
            'is_contact_payment' => true,
            'eet_device_id' => $built['device']->id,
            'lines' => [[
                'name' => 'Káva',
                'quantity' => '1',
                'unit' => 'ks',
                'unit_price' => '100',
                'vat_rate' => '21',
            ]],
        ]);

        $this->expectException(ValidationException::class);
        app(CreateMoneyS3ExportAction::class)->execute($built['company'], $built['user'], null, null);
    }
}
