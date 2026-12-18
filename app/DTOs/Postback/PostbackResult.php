<?php

namespace App\DTOs\Postback;

final readonly class PostbackResult
{
    public function __construct(
        public bool $isSuccess,
        public bool $isRetryable,
        public ?int $httpStatus,
        public ?string $responseBody,
        public ?string $errorMessage,
        public int $durationMs,
    ) {}
}