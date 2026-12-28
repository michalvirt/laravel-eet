<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Documents\CreateDocumentAction;
use App\Actions\Documents\StornoDocumentAction;
use App\Actions\Exports\CreateAccountingExportAction;
use App\Domain\Accounting\ExportFormat;
use App\Domain\Accounting\XsdValidator;
use App\Models\AccountingExport;
use App\Models\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\BuildsCompany;
use Tests\TestCase;

class AccountingExportTest extends TestCase
{
    use BuildsCompany, RefreshDatabase;

    public function test_sent_cash_receipt_is_marked_as_reported_by_another_system(): void
    {
        $built = $this->buildCompany();
        $this->sell($built);

        $money = $this->xml($this->export($built, ExportFormat::MoneyS3));
        $pohoda = $this->xml($this->export($built, ExportFormat::Pohoda));

        $this->assertStringContainsString('<PokDokl>', $money);
        $this->assertStringContainsString('<EETOdesl>2</EETOdesl>', $money);
        $this->assertStringContainsString('<CertEET>', $money);
        // The stand-in code is shorter than a real one, so Money's fixed-length field stays out.
        $this->assertStringNotContainsString('<FIK>', $money);
        $this->assertStringContainsString('<typ:stateEET>externally</typ:stateEET>', $pohoda);
    }

    public function test_each_document_goes_to_each_program_once(): void
    {
        $built = $this->buildCompany();
        $this->sell($built);
        $first = $this->export($built, ExportFormat::MoneyS3);

        $this->assertSame([1, 'money_s3'], [$first->documents()->count(), $first->format->value]);
        $this->assertSame(1, $this->export($built, ExportFormat::Pohoda)->documents_count);

        $this->expectException(ValidationException::class);
        $this->export($built, ExportFormat::MoneyS3);
    }

    public function test_an_export_larger_than_one_batch_holds_every_document_in_order(): void
    {
        $built = $this->buildCompany();
        $numbers = [];
        foreach (range(1, CreateAccountingExportAction::BATCH + 1) as $sale) {
            $numbers[] = $this->sell($built, key: "sale-{$sale}")->document_number;
        }

        $export = $this->export($built, ExportFormat::Pohoda);

        preg_match_all('/'.implode('|', $numbers).'/', $this->xml($export), $found);
        $this->assertSame($numbers, array_values(array_unique($found[0])));
        $this->assertSame(count($numbers), $export->documents()->count());
    }

    public function test_storno_is_exported_with_negative_amounts(): void
    {
        $built = $this->buildCompany();
        $original = $this->sell($built);
        app(StornoDocumentAction::class)->execute($original, $built['user'], 'cash');

        $money = $this->xml($this->export($built, ExportFormat::MoneyS3));
        $pohoda = $this->xml($this->export($built, ExportFormat::Pohoda));

        $this->assertStringContainsString('<Zaklad22>-82.64</Zaklad22>', $money);
        $this->assertStringContainsString('<DPH22>-17.36</DPH22>', $money);
        $this->assertStringContainsString('<Celkem>-100.00</Celkem>', $money);
        $this->assertStringContainsString('<typ:priceHigh>-82.64</typ:priceHigh>', $pohoda);
        $this->assertStringContainsString('<typ:priceHighVAT>-17.36</typ:priceHighVAT>', $pohoda);
    }

    public function test_period_selects_by_tax_date(): void
    {
        // Series carry the year, so the company is set up within it.
        $this->travelTo('2027-01-31 23:30:00 Europe/Prague');
        $built = $this->buildCompany();
        $january = $this->sell($built, key: 'january');
        $this->travelTo('2027-02-01 00:30:00 Europe/Prague');
        $this->sell($built, key: 'february');

        $export = $this->export($built, ExportFormat::MoneyS3, '2027-01-01', '2027-01-31');

        $this->assertSame([$january->id], $export->documents()->pluck('documents.id')->all());
    }

    public function test_nothing_is_marked_when_the_file_fails_the_schema(): void
    {
        $built = $this->buildCompany();
        $this->sell($built);
        $this->mock(XsdValidator::class)->shouldReceive('failure')->andReturn('Element X: not expected.');

        try {
            $this->export($built, ExportFormat::Pohoda);
            $this->fail('The export should have been refused.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Pohoda', $exception->errors()['export'][0]);
        }

        $this->assertDatabaseCount('accounting_exports', 0);
        $this->assertDatabaseCount('accounting_export_documents', 0);
        $this->assertSame([], Storage::disk('local')->files('exports/'.$built['company']->id));
    }

    public function test_screen_previews_the_selection_and_offers_the_history(): void
    {
        $built = $this->buildCompany();
        $this->sell($built);
        $this->sell($built, 'bank_transfer', 'waiting');
        $this->actingAs($built['user'])->withSession(['active_company_id' => $built['company']->id]);

        $this->get('/exports?format=pohoda')->assertInertia(fn (Assert $page) => $page
            ->component('Exports/Index')
            ->where('filters.format', 'pohoda')
            ->where('preview.ready', 1)
            ->where('preview.waiting', 1)
            ->has('exports', 0));

        $this->post('/exports', ['format' => 'pohoda'])
            ->assertRedirect('/exports?format=pohoda')
            ->assertSessionHas('success');

        $export = AccountingExport::query()->withoutGlobalScope('company')->sole();
        $this->get('/exports')->assertInertia(fn (Assert $page) => $page
            ->where('exports.0.format', 'Pohoda')
            ->where('exports.0.documents_count', 1));
        $download = $this->get("/exports/{$export->id}")->assertOk();
        $this->assertStringContainsString('pohoda-', (string) $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString('<dat:dataPack', $download->streamedContent());
        $this->assertNotNull($export->fresh()->last_downloaded_at);
    }

    public function test_unknown_program_and_reversed_period_are_refused(): void
    {
        $built = $this->buildCompany();
        $this->actingAs($built['user'])->withSession(['active_company_id' => $built['company']->id]);

        $this->post('/exports', [])->assertSessionHasErrors('format');
        $this->post('/exports', ['format' => 'money_s3', 'from' => '2027-02-01', 'to' => '2027-01-01'])
            ->assertSessionHasErrors('to');
    }

    public function test_export_of_another_company_cannot_be_downloaded(): void
    {
        $built = $this->buildCompany();
        $other = $this->buildCompany(ico: '00177041');
        $this->sell($other);
        $export = $this->export($other, ExportFormat::MoneyS3);

        $this->actingAs($built['user'])
            ->withSession(['active_company_id' => $built['company']->id])
            ->get("/exports/{$export->id}")
            ->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $built
     */
    private function sell(array $built, string $method = 'cash', string $key = 'sale'): Document
    {
        return app(CreateDocumentAction::class)->execute($built['company'], $built['user'], [
            'idempotency_key' => $key.'-'.$built['company']->id,
            'payment_method' => $method,
            'is_contact_payment' => $method === 'bank_transfer',
            'eet_device_id' => $built['device']->id,
            'lines' => [['name' => 'Káva', 'quantity' => '1', 'unit' => 'ks', 'unit_price' => '100', 'vat_rate' => '21']],
        ]);
    }

    /**
     * @param  array<string, mixed>  $built
     */
    private function export(array $built, ExportFormat $format, ?string $from = null, ?string $to = null): AccountingExport
    {
        return app(CreateAccountingExportAction::class)->execute($built['company'], $built['user'], $format, $from, $to);
    }

    private function xml(AccountingExport $export): string
    {
        return (string) Storage::disk('local')->get($export->file_path);
    }
}
