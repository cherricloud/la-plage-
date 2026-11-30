<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Guest extends Model
{
    protected $guarded = ['id'];

    // ID documents are personal data: encrypted at rest, never returned by default
    protected $casts = [
        'id_number' => 'encrypted',
        'passport_details' => 'encrypted:array',
    ];

    protected $hidden = ['id_number', 'passport_details'];

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function isForeign(): bool
    {
        return strtoupper($this->nationality) !== 'IN';
    }
}
