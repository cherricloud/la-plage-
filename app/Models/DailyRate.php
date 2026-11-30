<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyRate extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'date' => \App\Casts\DateOnly::class,
        'price' => 'decimal:2',
        'closed_to_arrival' => 'boolean',
        'closed_to_departure' => 'boolean',
        'stop_sell' => 'boolean',
    ];
}
