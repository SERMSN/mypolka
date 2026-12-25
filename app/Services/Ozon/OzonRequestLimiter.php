<?php

namespace App\Services\Ozon;

use App\Models\Seller;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Keeps outgoing Ozon requests inside the configured per-store limits.
 */
class OzonRequestLimiter
{
    public function acquire(Seller $store, string $method): void
    {
        if (! config('ozon.sync.rate_limit.enabled', true)) {
            return;
        }

        $methodKey = ltrim($method, '/');
        $methodLimit = config('ozon.sync.rate_limit.methods.'.$methodKey);

        if (is_array($methodLimit)) {
            $this->waitFor(
                $store,
                'method:'.$methodKey,
                (int) ($methodLimit['max_attempts'] ?? 1),
                (int) ($methodLimit['decay_seconds'] ?? 60),
                $method,
            );
        }

        $global = config('ozon.sync.rate_limit.global', []);

        $this->waitFor(
            $store,
            'global',
            (int) ($global['max_attempts'] ?? 50),
            (int) ($global['decay_seconds'] ?? 1),
            $method,
        );
    }

    private function waitFor(Seller $store, string $scope, int $maxAttempts, int $decaySeconds, string $method): void
    {
        $key = 'ozon:rate:'.$store->getKey().':'.$scope;
        $maxAttempts = max(1, $maxAttempts);
        $decaySeconds = max(1, $decaySeconds);

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);
            $maxWait = max(0, (int) config('ozon.sync.rate_limit.max_wait_seconds', 5));

            if ($seconds > $maxWait) {
                throw new OzonApiException(
                    429,
                    __('mypolka.ozon.rateLimited', ['method' => $method]),
                    $method,
                    $seconds,
                );
            }

            if ($seconds > 0) {
                sleep($seconds);
            }
        }

        RateLimiter::hit($key, $decaySeconds);
    }
}
