<?php

namespace App\Services\Postback;

use App\Enums\Postback\PostbackStatus;
use App\Repositories\PostbackDeliveryRepository;
use App\Repositories\PostbackAttemptRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class PostbackRecoveryService
{
    private const RECOVERY_DELAY = 60;

    private const RECOVERY_ERROR =
        'Processing lease expired. HTTP outcome is unknown.';

    public function __construct(
        protected PostbackDeliveryRepository $deliveryRepository,
        protected PostbackAttemptRepository $attemptRepository,
    ) {
    }

    public function recover(int $deliveryId): ?PostbackStatus
    {
        return DB::transaction(function () use ($deliveryId) {

            $delivery = $this->deliveryRepository
                ->lockExpiredProcessing($deliveryId);

            if ($delivery === null) {
                return null;
            }

            $token = $delivery->processing_token;

            if (empty($token)) {
                throw new RuntimeException(
                    "Missing processing token for delivery #{$deliveryId}"
                );
            }

            if ($delivery->attempt_count < $delivery->max_attempts) {

                $status = PostbackStatus::RETRYING;

                $updated = $this->deliveryRepository
                    ->markAsRetrying(
                        id: $delivery->id,
                        token: $token,
                        httpStatus: null,
                        error: self::RECOVERY_ERROR,
                        nextRetryAt: now()->addSeconds(
                            self::RECOVERY_DELAY
                        ),
                    );

            } else {

                $status = PostbackStatus::FAILED;

                $updated = $this->deliveryRepository
                    ->markAsFailed(
                        id: $delivery->id,
                        token: $token,
                        httpStatus: null,
                        error: self::RECOVERY_ERROR,
                    );
            }

            if (!$updated) {
                throw new RuntimeException(
                    "Failed to recover delivery #{$deliveryId}"
                );
            }

            $attemptUpdated = $this->attemptRepository
                ->markAsInterrupted(
                    deliveryId: $delivery->id,
                    attemptNumber: $delivery->attempt_count,
                    error: self::RECOVERY_ERROR,
                );

            if (!$attemptUpdated) {
                Log::warning('Missing unfinished postback attempt', [
                    'delivery_id' => $delivery->id,
                    'attempt_number' => $delivery->attempt_count,
                ]);
            }

            return $status;

        }, 3);
    }
}