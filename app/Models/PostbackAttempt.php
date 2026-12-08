<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PostbackAttempt extends Model
{
    protected $fillable = [
        'postback_delivery_id',
        'attempt_number',
        'http_status',
        'is_success',
        'response_body',
        'error_message',
        'duration_ms',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'http_status' => 'integer',
            'is_success' => 'boolean',
            'duration_ms' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function delivery()
    {
        return $this->belongsTo(
            PostbackDelivery::class,
            'postback_delivery_id'
        );
    }
}