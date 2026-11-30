<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChannelOutbox extends Model
{
    protected $table = 'channel_outbox';

    protected $guarded = ['id'];

    protected $casts = [
        'date_from' => \App\Casts\DateOnly::class,
        'date_to' => \App\Casts\DateOnly::class,
        'available_at' => 'datetime',
    ];

    public function connection(): BelongsTo
    {
        return $this->belongsTo(ChannelConnection::class, 'channel_connection_id');
    }
}
