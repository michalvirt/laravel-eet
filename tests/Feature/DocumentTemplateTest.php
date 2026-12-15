<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DocumentTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\BuildsCompany;
use Tests\TestCase;

class DocumentTemplateTest extends TestCase
{
    use BuildsCompany, RefreshDatabase;

    #[TestWith(['/document-templates'])]
    #[TestWith(['/documents'])]
    public function test_issue_and_template_reject_unsupported_payment_and_invalid_lines(string $path): void
    {
        $built = $this->buildCompany();
        $this->actingAs($built['user'])->withSession($this->companySession($built['company']->id))
            ->postJson($path, [
                'idempotency_key' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
                'name' => 'Test',
                'payment_method' => 'unsupported',
                'lines' => [['name' => 'Test', 'quantity' => 'one', 'unit_price' => '10', 'vat_rate' => '21']],
            ])->assertUnprocessable()->assertJsonValidationErrors(['payment_method', 'lines.0.quantity']);
        $this->assertDatabaseCount('document_templates', 0);
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_template_belongs_only_to_the_company_that_created_it(): void
    {
        $first = $this->buildCompany();
        $second = $this->buildCompany(ico: '00177041');

        $this->actingAs($first['user'])
            ->withSession($this->companySession($first['company']->id))
            ->post('/document-templates', [
                'name' => 'Káva',
                'payment_method' => 'cash',
                'is_contact_payment' => false,
                'lines' => [[
                    'name' => 'Káva',
                    'quantity' => '1',
                    'unit' => 'ks',
                    'unit_price' => '50',
                    'vat_rate' => '21',
                ]],
            ])
            ->assertRedirect();

        $template = DocumentTemplate::query()->withoutGlobalScope('company')->where('name', 'Káva')->first();
        $this->assertNotNull($template);
        $this->assertSame($first['company']->id, $template->company_id);

        $this->actingAs($first['user'])
            ->withSession($this->companySession($first['company']->id))
            ->get('/documents/create')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('templates.0.name', 'Káva')
                ->where('templates.0.lines.0.unit_price', '50'));

        $this->actingAs($second['user'])
            ->withSession($this->companySession($second['company']->id))
            ->get('/documents/create')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('templates', 0));

        $this->actingAs($second['user'])
            ->withSession($this->companySession($second['company']->id))
            ->delete('/document-templates/'.$template->id)
            ->assertNotFound();

        $this->assertNotNull(DocumentTemplate::query()->withoutGlobalScope('company')->find($template->id));
    }

    /**
     * @return array<string, mixed>
     */
    private function companySession(string $companyId): array
    {
        return [
            'active_company_id' => $companyId,
            'active_role' => 'owner',
            'login_at' => now()->timestamp,
            'last_activity_at' => now()->timestamp,
        ];
    }
}
