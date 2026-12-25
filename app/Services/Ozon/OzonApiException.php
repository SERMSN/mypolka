<?php

namespace App\Services\Ozon;

use RuntimeException;

class OzonApiException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly ?string $method = null,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    public function isRetryable(): bool
    {
        return $this->status === 0
            || $this->status === 408
            || $this->status === 429
            || $this->status >= 500;
    }
}
