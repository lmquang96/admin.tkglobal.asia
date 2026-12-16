<?php

namespace App\Services\Postback;

use App\Models\Conversion;
use App\Models\PostbackConfig;
use App\Models\PostbackDelivery;
use App\Enums\Postback\PostbackEvent;
use App\Enums\Postback\PostbackStatus;
use App\Repositories\PostbackDeliveryRepository;

class PostbackDeliveryService
{
    public function __construct(
        protected PostbackDeliveryRepository $repository,
        protected PostbackMacroService $macroService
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

        return $this->repository->createIfNotExists([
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
    }
}