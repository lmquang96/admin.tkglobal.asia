<?php

namespace App\Services\Postback;

use App\Models\Conversion;
use App\Enums\Postback\PostbackEvent;

class PostbackEventService
{
    protected const TRACKED_FIELDS = [
        'unit_price',
        'quantity',
        'commission_pub',
        'product_name',
        'order_time',
    ];

    public function __construct(
        protected PostbackConfigService $configService,
        protected PostbackMacroService $macroService,
        protected PostbackDeliveryService $deliveryService
    ) {}

    public function detectEvents(
        Conversion $conversion,
        array $original
    ): array {
        if ($conversion->wasRecentlyCreated) {
            return [
                PostbackEvent::CREATED,
            ];
        }

        $events = [];

        if ($conversion->wasChanged('status')) {

            $event = match ($conversion->status) {
                'Approved' => PostbackEvent::APPROVED,
                'Rejected' => PostbackEvent::REJECTED,
                default => PostbackEvent::UPDATED,
            };

            $events[] = $event;
        }

        if (
            $conversion->wasChanged('paid_at') &&
            $conversion->paid_at !== null &&
            ($original['paid_at'] ?? null) === null
        ) {
            $events[] = PostbackEvent::PAID;
        }

        if (
            empty($events) &&
            $conversion->wasChanged(self::TRACKED_FIELDS)
        ) {
            $events[] = PostbackEvent::UPDATED;
        }

        return $events;
    }

    public function generateEventId(
        Conversion $conversion,
        PostbackEvent $event,
        int $version
    ): string {
        return hash('sha256', implode(':', [
            $conversion->id,
            $event->value,
            $version,
        ]));
    }

    public function handle(
        Conversion $conversion,
        array $original,
        string $currency,
        string $commission
    ): array {
        $events = $this->detectEvents(
            $conversion,
            $original
        );

        if (empty($events)) {
            return [];
        }

        $version = $conversion->postback_version + 1;

        $conversion->postback_version = $version;

        $conversion->saveQuietly();

        $deliveries = [];

        foreach ($events as $event) {

            $eventId = $this->generateEventId(
                $conversion,
                $event,
                $version
            );

            $configs = $this->configService->resolveConfigs(
                // $conversion->user_id,
                8,
                $conversion->campaign_id,
                $event
            );

            if ($configs->isEmpty()) {
                continue;
            }

            $macroData = $this->macroService->buildMacroData(
                conversion: $conversion,
                event: $event,
                eventId: $eventId,
                currency: $currency,
                commission: $commission
            );

            foreach ($configs as $config) {

                $deliveries[] =
                    $this->deliveryService->createDelivery(
                        $config,
                        $conversion,
                        $event,
                        $eventId,
                        $macroData
                    );
            }
        }

        return $deliveries;
    }
}