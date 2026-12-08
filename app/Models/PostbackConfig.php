<?php

namespace App\Models;

use App\Enums\Postback\PostbackMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PostbackConfig extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'campaign_id',
        'name',
        'url',
        'method',
        'events',
        'headers',
        'body',
        'is_active',
        'max_attempts',
        'timeout',
    ];

    protected function casts(): array
    {
        return [
            'method' => PostbackMethod::class,
            'events' => 'array',
            'headers' => 'array',
            'body' => 'array',
            'is_active' => 'boolean',
            'max_attempts' => 'integer',
            'timeout' => 'integer',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function campaign()
    {
        return $this->belongsTo(Campaign::class);
    }

    public function deliveries()
    {
        return $this->hasMany(PostbackDelivery::class);
    }
}