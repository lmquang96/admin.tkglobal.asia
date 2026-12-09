<?php

namespace App\Services\Postback;

use App\Models\PostbackConfig;
use App\Enums\Postback\PostbackEvent;
use App\Repositories\PostbackConfigRepository;
use Illuminate\Database\Eloquent\Collection;

class PostbackConfigService
{
    public function __construct(
        protected PostbackConfigRepository $repository
    ) {}

    public function resolveConfigs(
        int $userId,
        int $campaignId,
        PostbackEvent $event
    ): Collection {
        $configs = $this->repository->getActiveConfigs(
            $userId,
            $campaignId,
            $event
        );

        $campaignConfigs = $configs
            ->where('campaign_id', $campaignId)
            ->values();

        if ($campaignConfigs->isNotEmpty()) {
            return $campaignConfigs;
        }

        return $configs
            ->whereNull('campaign_id')
            ->values();
    }
}