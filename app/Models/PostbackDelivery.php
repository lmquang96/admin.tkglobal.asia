<?php

namespace App\Models;

use App\Enums\Postback\PostbackEvent;
use App\Enums\Postback\PostbackMethod;
use App\Enums\Postback\PostbackStatus;
use Illuminate\Database\Eloquent\Model;

class PostbackDelivery extends Model
{
    protected $fillable = [
        'postback_config_id',
        'conversion_id',
        'user_id',
        'campaign_id',
        'event',
        'event_id',
        'url',
        'method',
        'headers',
        'payload',
        'status',
        'attempt_count',
        'max_attempts',
        'timeout',
        'http_status',
        'last_error',
        'next_retry_at',
        'last_attempt_at',
        'processing_until',
        'processing_token',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'event' => PostbackEvent::class,
            'method' => PostbackMethod::class,
            'status' => PostbackStatus::class,

            'headers' => 'array',
            'payload' => 'array',

            'attempt_count' => 'integer',
            'max_attempts' => 'integer',
            'timeout' => 'integer',
            'http_status' => 'integer',

            'next_retry_at' => 'datetime',
            'last_attempt_at' => 'datetime',
            'processing_until' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function config()
    {
        return $this->belongsTo(
            PostbackConfig::class,
            'postback_config_id'
        )->withTrashed();
    }

    public function conversion()
    {
        return $this->belongsTo(Conversion::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function campaign()
    {
        return $this->belongsTo(Campaign::class);
    }

    public function attempts()
    {
        return $this->hasMany(PostbackAttempt::class);
    }
}