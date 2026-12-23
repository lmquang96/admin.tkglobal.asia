<?php

namespace App\Jobs;

use App\Services\Postback\PostbackDeliveryService;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class SendPostbackJob implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public int $uniqueFor = 600;

    public function __construct(
        public int $deliveryId
    ) {
        $this->onConnection('redis');
        $this->onQueue('postbacks');
    }

    public function uniqueId(): string
    {
        return (string) $this->deliveryId;
    }

    public function uniqueVia(): Repository
    {
        return Cache::store('redis');
    }

    public function handle(
        PostbackDeliveryService $service
    ): void {
        $service->send($this->deliveryId);
    }
}