<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LinkHistory extends Model
{
    protected $fillable = [
        'sub1',
        'sub2',
        'sub3',
        'sub4'
    ];

    public function campaign()
    {
        return $this->belongsTo(Campaign::class);
    }

    public function click() {
        return $this->hasMany(Click::class);
    }
}
