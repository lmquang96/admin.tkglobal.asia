<?php

namespace App\Repositories;

use App\Models\PostbackDelivery;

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
}