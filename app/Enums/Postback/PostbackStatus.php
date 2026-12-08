<?php

namespace App\Enums\Postback;

enum PostbackStatus: string
{
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case SUCCESS = 'success';
    case RETRYING = 'retrying';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';
}