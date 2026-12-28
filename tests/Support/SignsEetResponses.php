<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Eet\EetSigner;

/**
 * A throwaway certification authority that signs answers like the tax
 * administrator does. No real certificate is involved.
 */
trait SignsEetResponses
{
    public const POK = 'b3a09b52-7c87-4014-a496-4c7a53cf9125-ff';

    /** @var array{leaf: string, key: string, bundle: string}|null */
    private ?array $authority = null;

    protected function trustTestAuthority(string $commonName = 'NEOSTRE - playground prostredi EET'): void
    {
        $config = tempnam(sys_get_temp_dir(), 'ssl');
        file_put_contents($config, "[req]\ndistinguished_name=dn\nstring_mask=utf8only\n[dn]\n[ca]\nbasicConstraints=critical,CA:TRUE\n[leaf]\nbasicConstraints=CA:FALSE\n");

        $make = function (array $subject, string $extensions, mixed $issuer = null, mixed $issuerKey = null) use ($config): array {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $config]);
            $options = ['config' => $config, 'digest_alg' => 'sha256', 'x509_extensions' => $extensions];
            $request = openssl_csr_new($subject, $key, $options);
            $certificate = openssl_csr_sign($request, $issuer, $issuerKey ?? $key, 30, $options, random_int(1, 1_000_000));
            openssl_x509_export($certificate, $pem);

            return [$certificate, $key, $pem];
        };

        [$root, $rootKey, $rootPem] = $make(['commonName' => 'Test Root'], 'ca');
        [$issuer, $issuerKey, $issuerPem] = $make(['commonName' => 'Test Issuing CA'], 'ca', $root, $rootKey);
        [, $leafKey, $leafPem] = $make([
            'commonName' => $commonName,
            'organizationName' => 'Generální finanční ředitelství',
            'organizationIdentifier' => 'NTRCZ-72080043',
        ], 'leaf', $issuer, $issuerKey);
        openssl_pkey_export($leafKey, $leafKeyPem, null, ['config' => $config]);

        $bundle = tempnam(sys_get_temp_dir(), 'eetca');
        file_put_contents($bundle, $issuerPem.$rootPem);
        unlink($config);

        config(['eet.response_ca_bundle' => $bundle]);
        $this->authority = ['leaf' => $leafPem, 'key' => $leafKeyPem, 'bundle' => $bundle];
    }

    protected function confirmationXml(string $messageUuid, string $pok = self::POK): string
    {
        return $this->signResponse('<eet:Odpoved xmlns:eet="http://fs.gov.cz/eet/schema/v4">'
            .'<eet:Hlavicka uuid_zpravy="'.$messageUuid.'" dat_prij="2027-01-02T10:00:00+01:00"/>'
            .'<eet:Potvrzeni pok="'.$pok.'" test="true"/>'
            .'<eet:Varovani kod_varov="1">EIC poplatnika se neshoduje</eet:Varovani>'
            .'</eet:Odpoved>');
    }

    protected function errorXml(string $messageUuid, string $code): string
    {
        return '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body>'
            .'<eet:Odpoved xmlns:eet="http://fs.gov.cz/eet/schema/v4">'
            .'<eet:Hlavicka uuid_zpravy="'.$messageUuid.'" dat_odmit="2027-01-02T10:00:00+01:00"/>'
            .'<eet:Chyba kod="'.$code.'" test="true">Chyba zpracovani</eet:Chyba>'
            .'</eet:Odpoved></soap:Body></soap:Envelope>';
    }

    private function signResponse(string $answer): string
    {
        return (new EetSigner)->sign($answer, $this->authority['leaf'], $this->authority['key']);
    }
}
