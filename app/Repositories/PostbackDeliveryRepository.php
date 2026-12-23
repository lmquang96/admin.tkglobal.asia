<?php

namespace App\Repositories;

use App\Models\PostbackDelivery;
use App\Enums\Postback\PostbackStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

class PostbackDeliveryRepository
{
    public function createIfNotExists(
        array $data
    ): PostbackDelivery {
        return PostbackDelivery::firstOrCreate(
            [
                'postback_config_id' =>
                    $data['postback_config_id'],

                'event_id' =>
                    $data['event_id'],
            ],
            $data
        );
    }

    public function findById(int $id): ?PostbackDelivery
    {
        return PostbackDelivery::query()->find($id);
    }

    public function claim(int $id): ?PostbackDelivery
    {
        $token = (string) Str::uuid();

        $now = now();

        $affected = PostbackDelivery::query()
            ->where('id', $id)
            ->whereIn('status', [
                PostbackStatus::PENDING->value,
                PostbackStatus::RETRYING->value,
            ])
            ->where('next_retry_at', '<=', $now)
            ->whereColumn('attempt_count', '<', 'max_attempts')
            ->update([
                'status' => PostbackStatus::PROCESSING->value,
                'processing_token' => $token,
                'processing_until' => $now->copy()->addSeconds(60),
                'attempt_count' => DB::raw('attempt_count + 1'),
                'last_attempt_at' => $now,
                'next_retry_at' => null,
            ]);

        if ($affected !== 1) {
            return null;
        }

        return PostbackDelivery::query()
            ->where('id', $id)
            ->where('processing_token', $token)
            ->first();
    }

    public function markAsSuccess(
        int $id,
        string $token,
        int $httpStatus
    ): bool {

        return PostbackDelivery::query()
            ->where('id', $id)
            ->where('status', PostbackStatus::PROCESSING->value)
            ->where('processing_token', $token)
            ->update([
                'status' => PostbackStatus::SUCCESS->value,
                'http_status' => $httpStatus,
                'last_error' => null,
                'sent_at' => now(),
                'next_retry_at' => null,
                'processing_token' => null,
                'processing_until' => null,
            ]) === 1;
    }

    public function markAsRetrying(
        int $id,
        string $token,
        ?int $httpStatus,
        string $error,
        CarbonInterface $nextRetryAt
    ): bool {

        return PostbackDelivery::query()
            ->where('id', $id)
            ->where('status', PostbackStatus::PROCESSING->value)
            ->where('processing_token', $token)
            ->whereColumn('attempt_count', '<', 'max_attempts')
            ->update([
                'status' => PostbackStatus::RETRYING->value,
                'http_status' => $httpStatus,
                'last_error' => $error,
                'next_retry_at' => $nextRetryAt,
                'processing_token' => null,
                'processing_until' => null,
            ]) === 1;
    }

    public function markAsFailed(
        int $id,
        string $token,
        ?int $httpStatus,
        string $error
    ): bool {

        return PostbackDelivery::query()
            ->where('id', $id)
            ->where('status', PostbackStatus::PROCESSING->value)
            ->where('processing_token', $token)
            ->update([
                'status' => PostbackStatus::FAILED->value,
                'http_status' => $httpStatus,
                'last_error' => $error,
                'next_retry_at' => null,
                'processing_token' => null,
                'processing_until' => null,
            ]) === 1;
    }

    private function dueDeliveriesQuery(): Builder
    {
        return PostbackDelivery::query()
            ->whereIn('status', [
                PostbackStatus::PENDING->value,
                PostbackStatus::RETRYING->value,
            ])
            ->where('next_retry_at', '<=', now())
            ->whereColumn('attempt_count', '<', 'max_attempts');
    }

    public function getDueDeliveryIds(
        int $chunkSize = 200
    ): LazyCollection {
        return $this->dueDeliveriesQuery()
            ->select('id')
            ->lazyById($chunkSize)
            ->pluck('id');
    }

    public function countDueDeliveries(): int
    {
        return $this->dueDeliveriesQuery()->count();
    }

    private function expiredProcessingQuery(): Builder
    {
        return PostbackDelivery::query()
            ->where('status', PostbackStatus::PROCESSING->value)
            ->whereNotNull('processing_until')
            ->where('processing_until', '<=', now());
    }

    public function getExpiredProcessingIds(
        int $chunkSize = 200
    ): LazyCollection {
        return $this->expiredProcessingQuery()
            ->select('id')
            ->lazyById($chunkSize)
            ->pluck('id');
    }

    public function countExpiredProcessing(): int
    {
        return $this->expiredProcessingQuery()->count();
    }

    public function lockExpiredProcessing(
        int $id
    ): ?PostbackDelivery {
        return PostbackDelivery::query()
            ->where('id', $id)
            ->where('status', PostbackStatus::PROCESSING->value)
            ->where('processing_until', '<=', now())
            ->lockForUpdate()
            ->first();
    }
}