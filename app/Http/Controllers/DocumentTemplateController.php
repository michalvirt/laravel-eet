<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Payments\PaymentMethod;
use App\Http\Requests\DocumentLineRules;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DocumentTemplateController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Document::class);
        $companyId = app(CompanyContext::class)->id();
        $template = DocumentTemplate::query()->create([
            'company_id' => $companyId,
            ...$this->attributes($request),
        ]);
        AuditLog::record('document_template.created', $template, [
            'name' => $template->name,
        ], $companyId, $request->user()->id);

        return back()->with('success', 'Šablona '.$template->name.' je uložená.');
    }

    public function update(Request $request, DocumentTemplate $template): RedirectResponse
    {
        $this->authorize('update', $template);
        $template->update($this->attributes($request, $template));
        AuditLog::record('document_template.updated', $template, [
            'name' => $template->name,
        ], $template->company_id, $request->user()->id);

        return back()->with('success', 'Šablona '.$template->name.' je upravená.');
    }

    public function destroy(Request $request, DocumentTemplate $template): RedirectResponse
    {
        $this->authorize('delete', $template);
        $name = $template->name;
        $template->delete();
        AuditLog::record('document_template.deleted', null, [
            'name' => $name,
        ], app(CompanyContext::class)->id(), $request->user()->id);

        return back()->with('success', 'Šablona '.$name.' je smazaná.');
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(Request $request, ?DocumentTemplate $template = null): array
    {
        $companyId = app(CompanyContext::class)->id();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('document_templates', 'name')->where('company_id', $companyId)->ignore($template)],
            'payment_method' => ['required', Rule::in(PaymentMethod::cases())],
            'is_contact_payment' => ['boolean'],
            'eet_device_id' => ['nullable', 'uuid', Rule::exists('eet_devices', 'id')->where('company_id', $companyId)],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_address' => ['nullable', 'string', 'max:255'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            ...DocumentLineRules::RULES,
        ], [
            'name.unique' => 'Šablona s tímto názvem už ve firmě je.',
        ]);

        return [
            'name' => $data['name'],
            'payment_method' => $data['payment_method'],
            'is_contact_payment' => (bool) ($data['is_contact_payment'] ?? false),
            'eet_device_id' => $data['eet_device_id'] ?? null,
            'customer_name' => ($data['customer_name'] ?? null) ?: null,
            'customer_address' => ($data['customer_address'] ?? null) ?: null,
            'customer_email' => ($data['customer_email'] ?? null) ?: null,
            'lines' => collect($data['lines'])->map(fn (array $line): array => [
                'name' => $line['name'],
                'quantity' => (string) $line['quantity'],
                'unit' => $line['unit'] ?? 'ks',
                'unit_price' => (string) $line['unit_price'],
                'vat_rate' => (string) $line['vat_rate'],
            ])->all(),
        ];
    }
}
