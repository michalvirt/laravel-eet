<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Eet\EetSigner;
use Tests\TestCase;

class EetSignerTest extends TestCase
{
    public function test_signature_uses_ws_security_and_verifies(): void
    {
        $material = $this->keyPair();
        $signer = new EetSigner;
        $signed = $signer->sign(
            '<Trzba xmlns="http://fs.gov.cz/eet/schema/v4"><Data celk_trzba="100.00"/></Trzba>',
            $material['certificate'],
            $material['key'],
        );

        $this->assertStringContainsString('wsu:Id="Body"', $signed);
        $this->assertStringContainsString('URI="#Body"', $signed);
        $this->assertStringContainsString('wsse:BinarySecurityToken', $signed);
        $this->assertStringContainsString('wsse:SecurityTokenReference', $signed);
        $this->assertStringContainsString('xmlenc#sha256', $signed);
        $this->assertStringContainsString('xmldsig-more#rsa-sha256', $signed);
        $this->assertStringContainsString('xml-exc-c14n#', $signed);
        $this->assertTrue($signer->verify($signed, $material['certificate']));

        $tampered = str_replace('100.00', '101.00', $signed);
        $this->assertFalse($signer->verify($tampered, $material['certificate']));
    }

    /**
     * @return array{certificate: string, key: string}
     */
    private function keyPair(): array
    {
        $private = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $csr = openssl_csr_new(['commonName' => 'CZ00000019'], $private);
        $certificate = openssl_csr_sign($csr, null, $private, 30);
        openssl_x509_export($certificate, $certificatePem);
        openssl_pkey_export($private, $keyPem);

        return ['certificate' => $certificatePem, 'key' => $keyPem];
    }
}
