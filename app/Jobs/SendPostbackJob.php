<?php

namespace App\Jobs;

use App\Services\Postback\PostbackDeliveryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendPostbackJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(
        public int $deliveryId
    ) {
        $this->onConnection('redis');
        $this->onQueue('postbacks');
    }

    public function handle(
        PostbackDeliveryService $service
    ): void {
        $service->send($this->deliveryId);
    }
}