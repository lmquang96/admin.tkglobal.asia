<?php

namespace App\Services\Postback;

use App\Models\Conversion;
use App\Models\PostbackConfig;
use App\Models\PostbackDelivery;
use App\Enums\Postback\PostbackEvent;
use App\Enums\Postback\PostbackStatus;
use App\Repositories\PostbackDeliveryRepository;
use App\DTOs\Postback\PostbackResult;
use App\Models\PostbackAttempt;
use App\Repositories\PostbackAttemptRepository;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;
use App\Jobs\SendPostbackJob;

class PostbackDeliveryService
{
    private const RETRY_DELAYS = [
        1 => 60,
        2 => 300,
        3 => 1800,
        4 => 7200,
    ];

    public function __construct(
        protected PostbackDeliveryRepository $repository,
        protected PostbackMacroService $macroService,
        protected PostbackAttemptRepository $attemptRepository,
        protected PostbackSenderService $senderService,
    ) {}

    public function createDelivery(
        PostbackConfig $config,
        Conversion $conversion,
        PostbackEvent $event,
        string $eventId,
        array $macroData
    ): PostbackDelivery {

        $rendered = $this->macroService->render(
            $config,
            $macroData
        );

        $delivery = $this->repository->createIfNotExists([
            'postback_config_id' => $config->id,
            'conversion_id' => $conversion->id,
            'user_id' => $conversion->user_id,
            'campaign_id' => $conversion->campaign_id,
            'event' => $event->value,
            'event_id' => $eventId,
            'url' => $rendered['url'],
            'method' => $rendered['method'],
            'headers' => $rendered['headers'],
            'payload' => $rendered['payload'],
            'status' => PostbackStatus::PENDING->value,
            'attempt_count' => 0,
            'max_attempts' => $config->max_attempts,
            'timeout' => $config->timeout,
            'next_retry_at' => now(),
        ]);

        if ($delivery->wasRecentlyCreated) {
            Log::info('Dispatching postback job', [
                'delivery_id' => $delivery->id,
            ]);
            
            SendPostbackJob::dispatch($delivery->id)
                ->afterCommit();
        }

        return $delivery;
    }

    public function send(int $deliveryId): void
    {
        $claimed = $this->claimDelivery($deliveryId);

        if ($claimed === null) {
            return;
        }

        [$delivery, $attempt] = $claimed;

        try {

            $result = $this->senderService->send($delivery);

        } catch (Throwable $e) {

            Log::error('Unexpected postback sender error', [
                'delivery_id' => $delivery->id,
                'attempt_id' => $attempt->id,
                'exception' => get_class($e),
            ]);

            $result = new PostbackResult(
                isSuccess: false,
                isRetryable: false,
                httpStatus: null,
                responseBody: null,
                errorMessage: 'Internal postback sender error.',
                durationMs: 0
            );
        }

        $this->finalizeDelivery(
            $delivery,
            $attempt,
            $result
        );
    }

    /**
     * @return array{PostbackDelivery, PostbackAttempt}|null
     */
    private function claimDelivery(int $deliveryId): ?array
    {
        return DB::transaction(function () use ($deliveryId) {

            $delivery = $this->repository->claim(
                $deliveryId
            );

            if ($delivery === null) {
                return null;
            }

            $attempt = $this->attemptRepository
                ->createAttempt($delivery);

            return [$delivery, $attempt];

        }, 3);
    }

    // càng thất bại nhiều lần thì khoảng thời gian chờ càng dài
    // Gửi lần đầu - Chờ 1 phút
    // Gửi lần 2 - Chờ 5 phút
    // Gửi lần 3 - Chờ 30 phút
    // Gửi lần 4 - Chờ 2 giờ
    // Gửi lần 5 - Thất bại là Failed hẳn

    private function calculateNextRetryAt(
        int $attemptCount
    ): CarbonInterface {

        $delay = self::RETRY_DELAYS[$attemptCount]
            ?? 7200;

        return now()->addSeconds($delay);
    }

    private function finalizeDelivery(
        PostbackDelivery $delivery,
        PostbackAttempt $attempt,
        PostbackResult $result
    ): void {

        DB::transaction(function () use (
            $delivery,
            $attempt,
            $result
        ) {

            $marked = $this->updateDeliveryStatus(
                $delivery,
                $result
            );

            if (!$marked) {

                Log::warning('Postback processing ownership lost', [
                    'delivery_id' => $delivery->id,
                    'attempt_id' => $attempt->id,
                ]);

                return;
            }

            $completed = $this->attemptRepository
                ->completeAttempt(
                    id: $attempt->id,
                    isSuccess: $result->isSuccess,
                    httpStatus: $result->httpStatus,
                    responseBody: $result->responseBody,
                    errorMessage: $result->errorMessage,
                    durationMs: $result->durationMs
                );

            if (!$completed) {
                throw new RuntimeException(
                    'Failed to finalize postback attempt.'
                );
            }

        }, 3);
    }

    private function updateDeliveryStatus(
        PostbackDelivery $delivery,
        PostbackResult $result
    ): bool {

        $token = $delivery->processing_token;

        // Trường hợp 1: Gửi thành công
        if ($result->isSuccess) {

            return $this->repository->markAsSuccess(
                id: $delivery->id,
                token: $token,
                httpStatus: $result->httpStatus
            );
        }

        $error = $result->errorMessage
            ?? 'Unknown postback error.';

        // Trường hợp 2: Có thể gửi lại
        if (
            $result->isRetryable &&
            $delivery->attempt_count < $delivery->max_attempts
        ) {

            return $this->repository->markAsRetrying(
                id: $delivery->id,
                token: $token,
                httpStatus: $result->httpStatus,
                error: $error,
                nextRetryAt: $this->calculateNextRetryAt(
                    $delivery->attempt_count
                )
            );
        }

        // Trường hợp 3: Thất bại vĩnh viễn
        // hoặc đã hết số lần gửi

        return $this->repository->markAsFailed(
            id: $delivery->id,
            token: $token,
            httpStatus: $result->httpStatus,
            error: $error
        );
    }
}