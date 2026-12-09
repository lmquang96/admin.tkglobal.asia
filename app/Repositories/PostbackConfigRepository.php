<?php

namespace App\Repositories;

use App\Models\PostbackConfig;
use App\Enums\Postback\PostbackEvent;
use Illuminate\Database\Eloquent\Collection;

class PostbackConfigRepository
{
    public function getActiveConfigs(
        int $userId,
        int $campaignId,
        PostbackEvent $event
    ): Collection {
        return PostbackConfig::query()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->where(function ($q) use ($campaignId) {
                $q->where('campaign_id', $campaignId)
                    ->orWhereNull('campaign_id');
            })
            ->whereJsonContains('events', $event->value)
            ->get();
    }
}