<?php

declare(strict_types=1);

namespace App\Domain\Ares;

use App\Domain\Identity\Ico;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

final class AresClient
{
    public function __construct(private readonly AresCompanyMapper $mapper) {}

    public function lookup(string $ico): AresLookupResult
    {
        $ico = Ico::normalize($ico);
        if (! Ico::enforced() && preg_match('/^CZ(\d{8})$/', $ico, $match)) {
            $ico = $match[1];
        }
        if (! preg_match('/^\d{8}$/', $ico) || (Ico::enforced() && ! Ico::isValid($ico))) {
            return new AresLookupResult('invalid');
        }

        if (Cache::get($this->circuitKey()) === 'open') {
            return new AresLookupResult('unavailable');
        }

        $cached = Cache::get($this->cacheKey($ico));
        if (is_array($cached)) {
            return new AresLookupResult(
                (string) $cached['outcome'],
                $cached['company'] ?? null,
                $cached['warnings'] ?? [],
            );
        }

        try {
            $response = Http::withOptions([
                'allow_redirects' => false,
                'connect_timeout' => config('ares.connect_timeout'),
                'timeout' => config('ares.timeout'),
            ])->withHeaders([
                'Accept' => 'application/json',
            ])->get(rtrim((string) config('ares.base_url'), '/').'/'.$ico);
        } catch (Throwable) {
            $this->recordFailure();

            return new AresLookupResult('unavailable');
        }

        if ($response->status() === 404) {
            $result = new AresLookupResult('not_found');
            Cache::put($this->cacheKey($ico), $result->toArray(), now()->addHour());

            return $result;
        }

        if ($response->status() >= 500 || $response->header('Content-Type') === null || ! str_contains((string) $response->header('Content-Type'), 'json')) {
            $this->recordFailure();

            return new AresLookupResult('unavailable');
        }

        if (strlen($response->body()) > (int) config('ares.max_bytes')) {
            return new AresLookupResult('unavailable');
        }

        try {
            /** @var array<string, mixed> $payload */
            $payload = json_decode($response->body(), true, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return new AresLookupResult('unavailable');
        }

        $result = $this->mapper->map($payload);
        $ttl = $result->outcome === 'unsupported_natural_person' || $result->outcome === 'found'
            ? now()->addDay()
            : now()->addHour();
        Cache::put($this->cacheKey($ico), [
            'outcome' => $result->outcome,
            'company' => $result->outcome === 'unsupported_natural_person' ? null : $result->company,
            'warnings' => $result->warnings,
        ], $ttl);

        return $result;
    }

    private function recordFailure(): void
    {
        Cache::add('ares:failures', 0, now()->addMinute());
        $count = Cache::increment('ares:failures');
        Cache::touch('ares:failures', now()->addMinute());
        if ($count >= 3) {
            Cache::put($this->circuitKey(), 'open', now()->addMinute());
        }
    }

    private function cacheKey(string $ico): string
    {
        return 'ares:lookup:'.$ico;
    }

    private function circuitKey(): string
    {
        return 'ares:circuit';
    }
}
