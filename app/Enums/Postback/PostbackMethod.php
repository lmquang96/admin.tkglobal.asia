<?php

namespace App\Enums\Postback;

enum PostbackMethod: string
{
    case GET = 'GET';
    case POST = 'POST';
}