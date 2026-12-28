<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Documents\CreateDocumentAction;
use App\Domain\Eet\FakeEetTransport;
use App\Models\AccountingExport;
use App\Models\CompanyUser;
use App\Models\DocumentSeries;
use App\Models\DocumentTemplate;
use App\Models\EetCertificate;
use App\Models\EetTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsCompany;
use Tests\TestCase;

/**
 * Every route of the application is listed here, so a new one cannot be added
 * without deciding who may use it.
 */
class PermissionMatrixTest extends TestCase
{
    use BuildsCompany, RefreshDatabase;

    private const ADMIN_ONLY = [
        'users.index', 'users.store', 'users.update', 'users.destroy', 'users.resend',
        'documents.storno', 'documents.send',
        'exports.index', 'exports.store', 'exports.download',
        'audit.index',
        'eet.queue.index', 'eet.queue.send', 'eet.sending.toggle', 'eet.transactions.index', 'eet.transactions.show',
        'certificates.index', 'certificates.store', 'certificates.revoke', 'certificates.destroy',
        'company.edit', 'company.update',
        'series.index', 'series.store', 'series.active', 'units.store', 'devices.store',
        'companies.create', 'companies.store', 'companies.ares', 'companies.archive', 'companies.destroy',
    ];

    private const EVERY_MEMBER = [
        'companies.index', 'companies.switch', 'companies.default',
        'documents.index', 'documents.create', 'documents.preview', 'documents.store', 'documents.show',
        'documents.present-qr', 'documents.confirm', 'documents.pdf', 'documents.email',
        'document-templates.store', 'document-templates.update', 'document-templates.destroy',
    ];

    /** Not tied to a role in a company. */
    private const ACCOUNT = ['two-factor.setup', 'password.change', 'password.change.store', 'no-access', 'companies.select'];

    public function test_every_application_route_is_classified(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_starts_with($route->getActionName(), 'App\\'))
            ->map(fn ($route): ?string => $route->getName())
            ->sort()->values()->all();

        $listed = collect([...self::ADMIN_ONLY, ...self::EVERY_MEMBER, ...self::ACCOUNT])->sort()->values()->all();

        $this->assertSame($listed, $routes);
    }

    public function test_user_is_refused_every_administrator_route(): void
    {
        $world = $this->world();

        foreach (self::ADMIN_ONLY as $name) {
            $response = $this->call_route($name, $world);

            $this->assertSame(403, $response->status(), "{$name} returned {$response->status()} for a user.");
        }
    }

    public function test_user_may_use_every_member_route(): void
    {
        Queue::fake();
        $world = $this->world();

        foreach (self::EVERY_MEMBER as $name) {
            $status = $this->call_route($name, $world)->status();

            $this->assertContains($status, [200, 302], "{$name} returned {$status} for a user.");
        }
    }

    /**
     * A company with one record of every kind, seen by a plain user.
     *
     * @return array<string, mixed>
     */
    private function world(): array
    {
        $built = $this->buildCompany();
        app(FakeEetTransport::class)->mode = 'temporary';
        $document = app(CreateDocumentAction::class)->execute($built['company'], $built['user'], [
            'idempotency_key' => 'matrix', 'payment_method' => 'bank_transfer', 'is_contact_payment' => true,
            'eet_device_id' => $built['device']->id,
            'lines' => [['name' => 'Káva', 'quantity' => '1', 'unit' => 'ks', 'unit_price' => '100', 'vat_rate' => '21']],
        ]);
        app(FakeEetTransport::class)->mode = 'success';
        app(CreateDocumentAction::class)->execute($built['company'], $built['user'], [
            'idempotency_key' => 'matrix-cash', 'payment_method' => 'cash', 'eet_device_id' => $built['device']->id,
            'lines' => [['name' => 'Čaj', 'quantity' => '1', 'unit' => 'ks', 'unit_price' => '50', 'vat_rate' => '21']],
        ]);
        $seller = User::factory()->create(['two_factor_confirmed_at' => now()]);
        $member = CompanyUser::query()->create(['company_id' => $built['company']->id, 'user_id' => $seller->id, 'role' => 'user']);
        $template = DocumentTemplate::query()->create(['company_id' => $built['company']->id, 'name' => 'Šablona', 'payment_method' => 'cash', 'lines' => []]);
        $export = AccountingExport::query()->create([
            'company_id' => $built['company']->id, 'user_id' => $built['user']->id, 'export_type' => 'all', 'format' => 'money_s3', 'documents_count' => 0,
            'file_path' => 'exports/none.xml', 'file_sha256' => str_repeat('a', 64), 'file_size' => 0, 'generator_version' => 'test', 'created_at' => now(),
        ]);

        return [
            'seller' => $seller, 'company' => $built['company'], 'device' => $built['device'], 'document' => $document,
            'member' => $member, 'template' => $template, 'export' => $export,
            'certificate' => EetCertificate::query()->first(),
            'series' => DocumentSeries::query()->first(), 'transaction' => EetTransaction::query()->first(),
        ];
    }

    private function call_route(string $name, array $world): TestResponse
    {
        $route = Route::getRoutes()->getByName($name);
        $parameters = collect($route->parameterNames())->mapWithKeys(fn (string $parameter): array => [
            $parameter => $parameter === 'company' ? $world['company']->id : $world[$parameter]->id,
        ])->all();
        $line = ['name' => 'Káva', 'quantity' => '1', 'unit' => 'ks', 'unit_price' => '100', 'vat_rate' => '21'];
        $body = match ($name) {
            'documents.preview' => ['lines' => [$line]],
            'documents.store' => ['company_id' => $world['company']->id, 'idempotency_key' => '00000000-0000-4000-8000-000000000001', 'payment_method' => 'cash', 'eet_device_id' => $world['device']->id, 'lines' => [$line]],
            'document-templates.store' => ['name' => 'Nová', 'payment_method' => 'cash', 'lines' => [$line]],
            'document-templates.update' => ['name' => 'Upravená', 'payment_method' => 'cash', 'lines' => [$line]],
            'documents.email' => ['customer_email' => 'customer@example.test'],
            'companies.default' => ['default' => true],
            default => [],
        };
        $this->actingAs($world['seller'])->withSession(['active_company_id' => $world['company']->id]);

        return $this->call($route->methods()[0], route($name, $parameters, false), $body);
    }
}
