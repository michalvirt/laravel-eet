<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class ContentSecurityPolicyTest extends TestCase
{
    public function test_production_like_csp_blocks_the_vite_dev_server(): void
    {
        $response = $this->get('/login');
        $csp = (string) $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringNotContainsString('5173', $csp);
        preg_match("/'nonce-([A-Za-z0-9]+)'/", $csp, $matches);
        $this->assertNotEmpty($matches[1] ?? null);
        $this->assertStringContainsString('nonce="'.$matches[1].'"', $response->getContent());
        $this->assertStringNotContainsString('[::1]', $csp);
        // "Back" after an in-app visit relies on the referrer; other origins get none.
        $this->assertSame('same-origin', $response->headers->get('Referrer-Policy'));
    }

    public function test_local_vite_dev_server_is_allowed(): void
    {
        $this->assertLocalViteDevServerCsp("http://127.0.0.1:5173\n");
    }

    public function test_ipv6_hot_file_allows_only_ipv4_vite_origin(): void
    {
        $this->assertLocalViteDevServerCsp("http://[::1]:5173\n");
    }

    private function assertLocalViteDevServerCsp(string $hotContents): void
    {
        $this->app['env'] = 'local';
        $hot = public_path('hot');
        $original = is_file($hot) ? file_get_contents($hot) : null;
        file_put_contents($hot, $hotContents);

        try {
            $csp = (string) $this->get('/login')->headers->get('Content-Security-Policy');
        } finally {
            if ($original === null) {
                if (is_file($hot)) {
                    unlink($hot);
                }
            } else {
                file_put_contents($hot, $original);
            }
        }

        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9]+'/", $csp);
        $this->assertStringContainsString('http://127.0.0.1:5173', $csp);
        $this->assertStringContainsString('ws://127.0.0.1:5173', $csp);
        $this->assertStringNotContainsString('[::1]', $csp);
        $this->assertStringContainsString("style-src 'self' 'unsafe-inline' http://localhost:5173", $csp);
    }
}
