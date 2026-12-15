<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Certificates\Pkcs12Inspector;
use RuntimeException;
use Tests\TestCase;

class Pkcs12InspectorTest extends TestCase
{
    public function test_reads_a_legacy_pkcs12_that_php_openssl_rejects(): void
    {
        $openssl = $this->openssl4();
        if ($openssl === null) {
            $this->markTestSkipped('OpenSSL 3/4 není k dispozici.');
        }

        config(['eet.openssl_binary' => $openssl]);
        $pkcs12 = $this->legacyPkcs12($openssl);

        $native = [];
        $this->assertFalse(openssl_pkcs12_read($pkcs12, $native, 'secret'));

        $inspected = (new Pkcs12Inspector)->inspect($pkcs12, 'secret');

        $this->assertSame('CZ27074358', $inspected['subject_eic']);
        $this->assertNotSame('', $inspected['private_key_pem']);
    }

    public function test_wrong_password_is_reported_without_a_stack_trace(): void
    {
        $openssl = $this->openssl4();
        if ($openssl === null) {
            $this->markTestSkipped('OpenSSL 3/4 není k dispozici.');
        }

        config(['eet.openssl_binary' => $openssl]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Heslo k certifikátu nesedí.');

        (new Pkcs12Inspector)->inspect($this->legacyPkcs12($openssl), 'spatne-heslo');
    }

    private function openssl4(): ?string
    {
        foreach ([
            '/opt/homebrew/opt/openssl@4/bin/openssl',
            '/opt/homebrew/opt/openssl@3/bin/openssl',
            '/usr/local/opt/openssl@3/bin/openssl',
        ] as $path) {
            if (is_executable($path)) {
                return $path;
            }
        }

        return null;
    }

    private function legacyPkcs12(string $openssl): string
    {
        $directory = sys_get_temp_dir().'/p12-test-'.bin2hex(random_bytes(4));
        mkdir($directory, 0700);
        $key = $directory.'/key.pem';
        $cert = $directory.'/cert.pem';
        $out = $directory.'/cert.p12';

        $this->mustRun([$openssl, 'req', '-x509', '-newkey', 'rsa:2048', '-keyout', $key, '-out', $cert, '-days', '2', '-nodes', '-subj', '/CN=CZ27074358']);
        $this->mustRun([$openssl, 'pkcs12', '-export', '-inkey', $key, '-in', $cert, '-out', $out, '-passout', 'pass:secret', '-legacy']);
        $binary = file_get_contents($out);
        array_map('unlink', [$key, $cert, $out]);
        rmdir($directory);

        return $binary === false ? '' : $binary;
    }

    /**
     * @param  list<string>  $command
     */
    private function mustRun(array $command): void
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            $this->fail('OpenSSL se nespustil.');
        }
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        $this->assertSame(0, $code);
    }
}
