<?php

namespace App\Enums\Postback;

enum PostbackEvent: string
{
    case CREATED = 'conversion.created';
    case UPDATED = 'conversion.updated';
    case APPROVED = 'conversion.approved';
    case REJECTED = 'conversion.rejected';
    case PAID = 'conversion.paid';
}