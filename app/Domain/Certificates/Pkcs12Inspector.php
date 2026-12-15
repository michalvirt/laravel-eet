<?php

declare(strict_types=1);

namespace App\Domain\Certificates;

use Carbon\CarbonImmutable;
use RuntimeException;
use Symfony\Component\Process\Process;

final class Pkcs12Inspector
{
    /**
     * @return array{serial: string, fingerprint_sha256: string, subject_eic: string, valid_from: CarbonImmutable, expires_at: CarbonImmutable, certificate_pem: string, private_key_pem: string}
     */
    public function inspect(string $binary, string $password): array
    {
        $certs = $this->read($binary, $password);

        $parsed = openssl_x509_parse($certs['cert']);
        if ($parsed === false) {
            throw new RuntimeException('Certifikát se nepodařilo přečíst.');
        }

        $subject = json_encode($parsed['subject'] ?? [], JSON_THROW_ON_ERROR).($parsed['name'] ?? '');
        if (! preg_match('/CZ[0-9]{8,10}/', $subject, $match)) {
            throw new RuntimeException('V certifikátu chybí EIČ.');
        }

        $fingerprint = openssl_x509_fingerprint($certs['cert'], 'sha256');
        if ($fingerprint === false) {
            throw new RuntimeException('Otisk certifikátu se nepodařilo spočítat.');
        }

        return [
            'serial' => strtolower((string) ($parsed['serialNumberHex'] ?? $parsed['serialNumber'])),
            'fingerprint_sha256' => strtolower($fingerprint),
            'subject_eic' => $match[0],
            'valid_from' => CarbonImmutable::createFromTimestampUTC((int) $parsed['validFrom_time_t']),
            'expires_at' => CarbonImmutable::createFromTimestampUTC((int) $parsed['validTo_time_t']),
            'certificate_pem' => $certs['cert'],
            'private_key_pem' => $certs['pkey'],
        ];
    }

    /**
     * @return array{cert: string, pkey: string}
     */
    private function read(string $binary, string $password): array
    {
        $certs = [];
        while (openssl_error_string() !== false) {
        }
        if ($binary !== '' && openssl_pkcs12_read($binary, $certs, $password) && isset($certs['cert'], $certs['pkey'])) {
            return ['cert' => $certs['cert'], 'pkey' => $certs['pkey']];
        }

        $openssl = $this->opensslBinary();
        if ($openssl === null) {
            throw new RuntimeException('Certifikát se nepodařilo otevřít. Zkontrolujte heslo a že jde o soubor .p12.');
        }

        $pem = $this->exportPem($openssl, $binary, $password);

        if (! preg_match('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $pem, $certificate)) {
            throw new RuntimeException('Certifikát se nepodařilo otevřít. Zkontrolujte heslo a že jde o soubor .p12.');
        }
        if (! preg_match('/-----BEGIN (?:RSA |ENCRYPTED )?PRIVATE KEY-----.*?-----END (?:RSA |ENCRYPTED )?PRIVATE KEY-----/s', $pem, $key)) {
            throw new RuntimeException('V souboru .p12 chybí soukromý klíč.');
        }

        return ['cert' => $certificate[0], 'pkey' => $key[0]];
    }

    private function exportPem(string $openssl, string $binary, string $password): string
    {
        $directory = sys_get_temp_dir().'/pkcs12-'.bin2hex(random_bytes(8));
        if (! mkdir($directory, 0700) && ! is_dir($directory)) {
            throw new RuntimeException('Certifikát se nepodařilo otevřít.');
        }

        $pkcs12Path = $directory.'/cert.p12';
        $passwordPath = $directory.'/password';
        file_put_contents($pkcs12Path, $binary);
        file_put_contents($passwordPath, $password);
        chmod($pkcs12Path, 0600);
        chmod($passwordPath, 0600);

        try {
            $legacy = $this->run($openssl, $pkcs12Path, $passwordPath, true);
            if ($this->pemHasKeyAndCertificate($legacy['stdout'])) {
                return $legacy['stdout'];
            }

            $modern = $this->run($openssl, $pkcs12Path, $passwordPath, false);
            if ($this->pemHasKeyAndCertificate($modern['stdout'])) {
                return $modern['stdout'];
            }

            $detail = $legacy['stderr'].$modern['stderr'];
            if (stripos($detail, 'invalid password') !== false || stripos($detail, 'mac verify') !== false) {
                throw new RuntimeException('Heslo k certifikátu nesedí.');
            }

            throw new RuntimeException('Certifikát se nepodařilo otevřít. Zkontrolujte heslo a že jde o soubor .p12.');
        } finally {
            @unlink($pkcs12Path);
            @unlink($passwordPath);
            @rmdir($directory);
        }
    }

    /**
     * @return array{stdout: string, stderr: string}
     */
    private function run(string $openssl, string $pkcs12Path, string $passwordPath, bool $legacy): array
    {
        $command = [$openssl, 'pkcs12', '-in', $pkcs12Path, '-passin', 'file:'.$passwordPath, '-nodes'];
        if ($legacy) {
            $command[] = '-legacy';
        }

        $process = new Process($command);
        $process->setTimeout(15);
        $process->run();

        return [
            'stdout' => $process->getOutput(),
            'stderr' => $process->getErrorOutput(),
        ];
    }

    private function pemHasKeyAndCertificate(string $pem): bool
    {
        return str_contains($pem, '-----BEGIN CERTIFICATE-----')
            && (str_contains($pem, 'PRIVATE KEY-----'));
    }

    private function opensslBinary(): ?string
    {
        $configured = config('eet.openssl_binary');
        $candidates = array_filter([
            is_string($configured) ? $configured : null,
            '/opt/homebrew/opt/openssl@4/bin/openssl',
            '/opt/homebrew/opt/openssl@3/bin/openssl',
            '/usr/local/opt/openssl@4/bin/openssl',
            '/usr/local/opt/openssl@3/bin/openssl',
            '/usr/bin/openssl',
        ]);

        foreach ($candidates as $path) {
            if ($path !== '' && is_executable($path)) {
                return $path;
            }
        }

        return null;
    }
}
