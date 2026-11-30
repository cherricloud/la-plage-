<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxRule extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'min_amount' => 'decimal:2',
        'max_amount' => 'decimal:2',
        'rate' => 'decimal:2',
        'effective_from' => \App\Casts\DateOnly::class,
        'effective_to' => \App\Casts\DateOnly::class,
    ];
}
