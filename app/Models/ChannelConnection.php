<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChannelConnection extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'credentials' => 'encrypted:array',
        'last_full_sync_at' => 'datetime',
    ];

    protected $hidden = ['credentials'];

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(ChannelMapping::class);
    }

    public function externalId(string $type, int $localId): ?string
    {
        return $this->mappings->first(fn ($m) => $m->local_type === $type && (int) $m->local_id === $localId)?->external_id;
    }
}
