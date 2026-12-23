<?php

namespace App\Repositories;

use App\Models\PostbackAttempt;
use App\Models\PostbackDelivery;
use Illuminate\Database\Eloquent\Collection;

class PostbackAttemptRepository
{
    private const MAX_RESPONSE_BYTES = 4096;

    public function createAttempt(
        PostbackDelivery $delivery
    ): PostbackAttempt {

        return PostbackAttempt::create([
            'postback_delivery_id' => $delivery->id,
            'attempt_number' => $delivery->attempt_count,
            'http_status' => null,
            'is_success' => null,
            'response_body' => null,
            'error_message' => null,
            'duration_ms' => null,
            'started_at' => $delivery->last_attempt_at ?? now(),
            'finished_at' => null,
        ]);
    }

    public function completeAttempt(
        int $id,
        bool $isSuccess,
        ?int $httpStatus,
        ?string $responseBody,
        ?string $errorMessage,
        int $durationMs
    ): bool {

        return PostbackAttempt::query()
            ->where('id', $id)
            ->whereNull('finished_at')
            ->update([
                'is_success' => $isSuccess,
                'http_status' => $httpStatus,
                'response_body' => $responseBody !== null
                ? mb_strcut(
                    $responseBody,
                    0,
                    self::MAX_RESPONSE_BYTES,
                    'UTF-8'
                )
                : null,
                'error_message' => $errorMessage,
                'duration_ms' => $durationMs,
                'finished_at' => now(),
            ]) === 1;
    }

    public function findById(int $id): ?PostbackAttempt
    {
        return PostbackAttempt::query()->find($id);
    }

    public function getByDeliveryId(
        int $deliveryId
    ): Collection {

        return PostbackAttempt::query()
            ->where('postback_delivery_id', $deliveryId)
            ->orderBy('attempt_number')
            ->get();
    }

    public function markAsInterrupted(
        int $deliveryId,
        int $attemptNumber,
        string $error
    ): bool {
        return PostbackAttempt::query()
            ->where('postback_delivery_id', $deliveryId)
            ->where('attempt_number', $attemptNumber)
            ->whereNull('finished_at')
            ->update([
                'is_success' => null,
                'http_status' => null,
                'response_body' => null,
                'error_message' => $error,
                'duration_ms' => null,
                'finished_at' => now(),
            ]) === 1;
    }
}