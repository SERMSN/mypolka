<?php

namespace App\Services\Ozon;

use RuntimeException;

class OzonApiException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        string $message,
    ) {
        parent::__construct($message);
    }
}
