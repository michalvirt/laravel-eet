<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Certificates\Pkcs12Inspector;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\DocumentSeries;
use App\Models\EetCertificate;
use App\Models\EetDevice;
use App\Models\EetUnit;
use App\Models\User;

trait BuildsCompany
{
    /**
     * @return array{user: User, company: Company, device: EetDevice}
     */
    protected function buildCompany(string $role = 'owner', bool $eet = true, string $ico = '27074358'): array
    {
        $user = User::factory()->create([
            'two_factor_confirmed_at' => now(),
        ]);

        $company = Company::query()->create([
            'name' => 'Pokladna s.r.o.',
            'ico' => $ico,
            'legal_form_code' => '112',
            'dic' => 'CZ'.$ico,
            'is_vat_payer' => true,
            'scope_acknowledged_at' => now(),
            'scope_acknowledged_by' => $user->id,
            'street' => 'Testovací 1',
            'city' => 'Praha',
            'zip' => '11000',
            'iban' => 'CZ6508000000192000145399',
            'bank_account' => '19-2000145399/0800',
            'eet_enabled' => $eet,
            'eet_eic' => 'CZ'.$ico,
            'eet_qr_trigger' => 'payment_confirmed',
            'ares_source' => 'manual',
        ]);

        CompanyUser::query()->create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role' => $role,
        ]);

        $unit = EetUnit::query()->create([
            'company_id' => $company->id,
            'id_jednotky' => '11',
            'name' => 'Provozovna',
            'is_active' => true,
        ]);

        $binary = $this->pkcs12();
        $inspected = app(Pkcs12Inspector::class)->inspect($binary, 'secret');
        $certificate = EetCertificate::query()->create([
            'company_id' => $company->id,
            'label' => 'Pokladna',
            'certificate_encrypted' => base64_encode($binary),
            'password_encrypted' => 'secret',
            'serial' => $inspected['serial'],
            'fingerprint_sha256' => $inspected['fingerprint_sha256'],
            'subject_eic' => 'CZ'.$ico,
            'valid_from' => now()->subDay(),
            'expires_at' => now()->addYear(),
            'environment' => 'playground',
            'status' => 'active',
            'uploaded_by' => $user->id,
        ]);

        $device = EetDevice::query()->create([
            'company_id' => $company->id,
            'eet_unit_id' => $unit->id,
            'id_pokl' => 'POKL1',
            'name' => 'iPad',
            'eet_certificate_id' => $certificate->id,
            'money_place_code' => 'PRODEJ01',
            'is_active' => true,
        ]);

        $year = now()->timezone('Europe/Prague')->format('y');
        foreach (['cash' => 'PH'.$year, 'transfer' => 'FV'.$year] as $kind => $prefix) {
            DocumentSeries::query()->create([
                'company_id' => $company->id,
                'eet_device_id' => $device->id,
                'kind' => $kind,
                'prefix' => $prefix,
                'next_number' => 1,
                'is_active' => true,
            ]);
        }

        return ['user' => $user, 'company' => $company, 'device' => $device];
    }

    protected function pkcs12(): string
    {
        $private = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $csr = openssl_csr_new(['commonName' => 'CZ27074358'], $private);
        $certificate = openssl_csr_sign($csr, null, $private, 365);
        openssl_pkcs12_export($certificate, $binary, $private, 'secret');

        return $binary;
    }
}
