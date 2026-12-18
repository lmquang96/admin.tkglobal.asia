<?php

namespace App\Services\Postback;

use App\DTOs\Postback\PostbackResult;
use App\Enums\Postback\PostbackMethod;
use App\Models\PostbackDelivery;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class PostbackSenderService
{
    private const CONNECT_TIMEOUT = 3;

    private const MAX_RESPONSE_BYTES = 4096;

    // Methods

    private function validateUrl(string $url): void
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException(
                'Invalid postback URL.'
            );
        }

        $parts = parse_url($url);

        if (
            $parts === false ||
            empty($parts['host']) ||
            !in_array(
                strtolower($parts['scheme'] ?? ''),
                ['http', 'https'],
                true
            )
        ) {
            throw new InvalidArgumentException(
                'Unsupported postback URL.'
            );
        }

        if (
            isset($parts['user']) ||
            isset($parts['pass']) ||
            isset($parts['fragment'])
        ) {
            throw new InvalidArgumentException(
                'URL credentials and fragments are not allowed.'
            );
        }
    }

    private function isRetryableStatus(int $status): bool
    {
        return in_array($status, [408, 429], true)
            || ($status >= 500 && $status <= 599);
    }

    public function send(
        PostbackDelivery $delivery
    ): PostbackResult {

        $startedAt = hrtime(true);

        try {

            $this->validateUrl($delivery->url);

            $request = Http::connectTimeout(
                    self::CONNECT_TIMEOUT
                )
                ->timeout($delivery->timeout)
                ->withoutRedirecting()
                ->withHeaders($delivery->headers ?? []);

            $options = match ($delivery->method) {

                PostbackMethod::GET => [],

                PostbackMethod::POST => [
                    'json' => $delivery->payload ?? [],
                ],
            };

            $response = $request->send(
                $delivery->method->value,
                $delivery->url,
                $options
            );

            $httpStatus = $response->status();

            $isSuccess = $response->successful();

            return new PostbackResult(
                isSuccess: $isSuccess,

                isRetryable: !$isSuccess
                    && $this->isRetryableStatus($httpStatus),

                httpStatus: $httpStatus,

                responseBody: $this->truncate(
                    $response->body()
                ),

                errorMessage: $isSuccess
                    ? null
                    : "HTTP {$httpStatus}",

                durationMs: $this->getDurationMs($startedAt)
            );

        } catch (ConnectionException $e) {

            return new PostbackResult(
                isSuccess: false,
                isRetryable: true,
                httpStatus: null,
                responseBody: null,
                errorMessage: 'HTTP connection failed.',
                durationMs: $this->getDurationMs($startedAt)
            );

        } catch (InvalidArgumentException $e) {

            return new PostbackResult(
                isSuccess: false,
                isRetryable: false,
                httpStatus: null,
                responseBody: null,
                errorMessage: 'Invalid postback request.',
                durationMs: $this->getDurationMs($startedAt)
            );
        }
    }

    private function getDurationMs(int $startedAt): int
    {
        return (int) round(
            (hrtime(true) - $startedAt) / 1_000_000
        );
    }

    private function truncate(string $value): string
    {
        return mb_strcut(
            mb_scrub($value, 'UTF-8'),
            0,
            self::MAX_RESPONSE_BYTES,
            'UTF-8'
        );
    }
}