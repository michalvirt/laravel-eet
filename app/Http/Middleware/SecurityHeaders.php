<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Vite::cspNonce() === null) {
            Vite::useCspNonce();
        }

        $response = $next($request);
        $this->addNonceToScripts($response);
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        // Own pages need the referrer: Inertia visits are XHR, so without it "back"
        // would lead to the last full page load. Nothing is sent to other origins.
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), bluetooth=()');
        $response->headers->set('Content-Security-Policy', $this->contentSecurityPolicy());

        return $response;
    }

    private function contentSecurityPolicy(): string
    {
        $script = ["'self'"];
        $nonce = Vite::cspNonce();
        if (is_string($nonce) && $nonce !== '') {
            $script[] = "'nonce-{$nonce}'";
        }
        $style = ["'self'", "'unsafe-inline'"];
        $connect = ["'self'"];
        $img = ["'self'", 'data:'];

        $viteOrigins = $this->viteDevServers();
        foreach ($viteOrigins as $vite) {
            $script[] = $vite;
            $style[] = $vite;
            $connect[] = $vite;
            $connect[] = preg_replace('#^http#', 'ws', $vite) ?? $vite;
            $img[] = $vite;
        }
        if ($viteOrigins !== []) {
            $script[] = "'unsafe-eval'";
        }

        return implode('; ', [
            "default-src 'self'",
            'img-src '.implode(' ', $img),
            'style-src '.implode(' ', $style),
            'script-src '.implode(' ', $script),
            'connect-src '.implode(' ', $connect),
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ]);
    }

    /**
     * @return list<string>
     */
    private function viteDevServers(): array
    {
        if (! app()->environment('local')) {
            return [];
        }

        $hot = public_path('hot');
        if (! is_file($hot)) {
            return [];
        }

        $origin = trim((string) file_get_contents($hot));
        if (! preg_match('#^(https?)://(?:localhost|127\.0\.0\.1|\[[0-9a-fA-F:]+\])(?::(\d+))?$#', $origin, $matches)) {
            return [];
        }

        $port = $matches[2] ?? null;
        // Bracketed IPv6 hosts are invalid CSP sources in Chromium, so a hot
        // file of http://[::1]:5173 is mapped to loopback names only.
        $hosts = ['localhost', '127.0.0.1'];
        $origins = [];
        foreach ($hosts as $host) {
            $origins[] = $matches[1].'://'.$host.($port !== null ? ':'.$port : '');
        }

        return array_values(array_unique($origins));
    }

    private function addNonceToScripts(Response $response): void
    {
        $nonce = Vite::cspNonce();
        $content = $response->getContent();
        if (! is_string($nonce) || $nonce === '' || ! is_string($content) || ! str_contains($content, '<script')) {
            return;
        }

        $updated = preg_replace(
            '/<script\b(?![^>]*\bnonce=)/i',
            '<script nonce="'.htmlspecialchars($nonce, ENT_QUOTES).'"',
            $content,
        );
        if (! is_string($updated) || $updated === $content) {
            return;
        }

        $original = $response instanceof HttpResponse ? $response->original : null;
        $response->setContent($updated);
        if ($original !== null && $response instanceof HttpResponse) {
            $response->original = $original;
        }
    }
}
