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

    public function test_a_user_may_edit_a_company_template_but_another_company_may_not(): void
    {
        $first = $this->buildCompany(role: 'user');
        $second = $this->buildCompany(ico: '00177041');
        $template = DocumentTemplate::query()->create([
            'company_id' => $first['company']->id, 'name' => 'Káva', 'payment_method' => 'cash', 'lines' => [],
        ]);
        $changes = [
            'name' => 'Káva velká',
            'payment_method' => 'cash',
            'lines' => [['name' => 'Káva', 'quantity' => '1', 'unit' => 'ks', 'unit_price' => '70', 'vat_rate' => '21']],
        ];

        $this->actingAs($second['user'])
            ->withSession($this->companySession($second['company']->id))
            ->put('/document-templates/'.$template->id, $changes)
            ->assertNotFound();

        $this->actingAs($first['user'])
            ->withSession($this->companySession($first['company']->id))
            ->put('/document-templates/'.$template->id, $changes)
            ->assertSessionHasNoErrors();

        $template = DocumentTemplate::query()->withoutGlobalScope('company')->findOrFail($template->id);
        $this->assertSame(['Káva velká', '70'], [$template->name, $template->lines[0]['unit_price']]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'document_template.updated']);
    }

    /**
     * @return array<string, mixed>
     */
    private function companySession(string $companyId): array
    {
        return [
            'active_company_id' => $companyId,
            'active_role' => 'admin',
            'login_at' => now()->timestamp,
            'last_activity_at' => now()->timestamp,
        ];
    }
}
