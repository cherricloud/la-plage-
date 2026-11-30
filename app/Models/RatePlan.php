<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RatePlan extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'is_active' => 'boolean',
        'is_refundable' => 'boolean',
        'derive_value' => 'decimal:2',
    ];

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class, 'parent_rate_plan_id');
    }

    public function dailyRates(): HasMany
    {
        return $this->hasMany(DailyRate::class);
    }
}
