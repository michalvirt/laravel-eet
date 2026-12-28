<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Documents\CreateDocumentAction;
use App\Models\Document;
use App\Models\EetCertificate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\BuildsCompany;
use Tests\TestCase;

class CertificateManagementTest extends TestCase
{
    use BuildsCompany, RefreshDatabase;

    public function test_blocked_certificate_signs_nothing_further(): void
    {
        $built = $this->buildCompany();
        $certificate = $this->certificate($built);
        $this->asAdmin($built);

        $this->post("/settings/certificates/{$certificate->id}/revoke")->assertSessionHasNoErrors();

        $this->assertSame('revoked', $certificate->fresh()->status);
        $this->assertNotNull($certificate->fresh()->revoked_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'certificate.revoked']);
        $this->get('/settings/certificates')->assertInertia(fn (Assert $page) => $page
            ->where('certificates.0.status', 'revoked')
            ->where('certificate_warning.days', null));
        $this->expectException(ValidationException::class);
        $this->sell($built);
    }

    public function test_unused_certificate_can_be_deleted_and_is_unassigned_from_registers(): void
    {
        $built = $this->buildCompany();
        $certificate = $this->certificate($built);
        $this->asAdmin($built);

        $this->delete("/settings/certificates/{$certificate->id}")->assertSessionHasNoErrors();

        $this->assertDatabaseCount('eet_certificates', 0);
        $this->assertNull($built['device']->fresh()->eet_certificate_id);
    }

    public function test_certificate_that_signed_a_message_cannot_be_deleted(): void
    {
        $built = $this->buildCompany();
        $certificate = $this->certificate($built);
        $this->sell($built);
        $this->asAdmin($built);

        $this->get('/settings/certificates')->assertInertia(fn (Assert $page) => $page->where('certificates.0.deletable', false));
        $this->delete("/settings/certificates/{$certificate->id}")->assertSessionHasErrors('certificate');

        $this->assertDatabaseCount('eet_certificates', 1);
    }

    public function test_certificate_of_another_company_is_not_found(): void
    {
        $built = $this->buildCompany();
        $other = $this->buildCompany(ico: '00177041');
        $foreign = $this->certificate($other);
        $this->asAdmin($built);

        $this->post("/settings/certificates/{$foreign->id}/revoke")->assertNotFound();
        $this->delete("/settings/certificates/{$foreign->id}")->assertNotFound();
    }

    public function test_the_same_certificate_cannot_be_stored_twice(): void
    {
        $built = $this->buildCompany();
        $built['company']->forceFill(['eet_eic' => 'CZ27074358'])->save();
        $binary = $this->pkcs12();
        $this->asAdmin($built);
        $upload = fn () => $this->post('/settings/certificates', [
            'label' => 'Druhý',
            'password' => 'secret',
            'certificate' => UploadedFile::fake()->createWithContent('a.p12', $binary),
        ]);

        // Self-signed test certificates share serial number 0, so free it first.
        $this->delete('/settings/certificates/'.$this->certificate($built)->id);

        $upload()->assertSessionHasNoErrors();
        $upload()->assertSessionHasErrors(['certificate' => 'Tento certifikát už je nahraný.']);
    }

    public function test_warning_follows_the_newest_usable_certificate(): void
    {
        $built = $this->buildCompany();
        $old = $this->certificate($built);
        $this->asAdmin($built);
        $warning = fn (): mixed => $this->get('/documents')->viewData('page')['props']['certificate_warning'];

        $this->assertNull($warning());
        $old->forceFill(['expires_at' => now()->addDays(10)->addHour()])->save();
        $this->assertSame(['days' => 10], $warning());

        $new = $old->replicate();
        $new->forceFill(['serial' => 'new', 'fingerprint_sha256' => str_repeat('b', 64), 'expires_at' => now()->addYear()])->save();
        $this->assertNull($warning());

        EetCertificate::query()->withoutGlobalScope('company')->update(['expires_at' => now()->subDay()]);
        $this->assertSame(['days' => null], $warning());

        $built['company']->forceFill(['eet_enabled' => false])->save();
        $this->assertNull($warning());
    }

    /**
     * @param  array<string, mixed>  $built
     */
    private function asAdmin(array $built): void
    {
        $this->actingAs($built['user'])->withSession(['active_company_id' => $built['company']->id]);
    }

    /**
     * @param  array<string, mixed>  $built
     */
    private function certificate(array $built): EetCertificate
    {
        return EetCertificate::query()->withoutGlobalScope('company')->where('company_id', $built['company']->id)->sole();
    }

    /**
     * @param  array<string, mixed>  $built
     */
    private function sell(array $built): Document
    {
        return app(CreateDocumentAction::class)->execute($built['company'], $built['user'], [
            'idempotency_key' => 'certificate-sale',
            'payment_method' => 'cash',
            'eet_device_id' => $built['device']->id,
            'lines' => [['name' => 'Káva', 'quantity' => '1', 'unit' => 'ks', 'unit_price' => '100', 'vat_rate' => '21']],
        ]);
    }
}
