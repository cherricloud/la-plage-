<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IcalFeed extends Model
{
    public const CHANNELS = ['airbnb' => 'Airbnb', 'booking_com' => 'Booking.com', 'agoda' => 'Agoda', 'other' => 'Other (VRBO, Google, …)'];

    protected $guarded = ['id'];

    protected $casts = ['import_url' => 'encrypted', 'last_synced_at' => 'datetime'];

    protected $hidden = ['import_url', 'export_token'];

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    /** Reservations made by this feed carry this prefix in external_id. */
    public function externalPrefix(): string
    {
        return "ical-{$this->id}-";
    }

    /** Booking source used for reservations imported from this feed. */
    public function source(): string
    {
        return $this->channel === 'other' ? 'ota' : $this->channel;
    }

    public function exportUrl(): string
    {
        return url("/ical/{$this->export_token}.ics");
    }
}
