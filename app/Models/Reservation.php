<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reservation extends Model
{
    public const ACTIVE = ['hold', 'confirmed', 'checked_in'];

    protected $guarded = ['id'];

    protected $casts = [
        'arrival' => \App\Casts\DateOnly::class,
        'departure' => \App\Casts\DateOnly::class,
        'room_total' => 'decimal:2',
        'tax_total' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'paid_total' => 'decimal:2',
        'hold_expires_at' => 'datetime',
        'checked_in_at' => 'datetime',
        'checked_out_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(ReservationRoom::class);
    }

    public function charges(): HasMany
    {
        return $this->hasMany(FolioCharge::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function nights(): int
    {
        return (int) $this->arrival->diffInDays($this->departure);
    }

    public function balance(): float
    {
        return round((float) $this->grand_total - (float) $this->paid_total, 2);
    }
}
