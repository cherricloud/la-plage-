<?php

namespace App\Services;

use App\Models\ChannelConnection;
use App\Models\ChannelOutbox;

/**
 * Every change to availability, rates or restrictions is written to the outbox here.
 * The channel:push command sends it to the provider and retries on failure,
 * so a booking never waits on (or fails because of) Channex or Aiosell.
 */
class ChannelSync
{
    public function queue(int $propertyId, string $kind, ?int $roomTypeId, ?int $ratePlanId, string $from, string $to): void
    {
        $connections = ChannelConnection::where('property_id', $propertyId)
            ->whereIn('status', ['testing', 'live'])->pluck('id');

        foreach ($connections as $id) {
            ChannelOutbox::create([
                'channel_connection_id' => $id,
                'kind' => $kind,
                'room_type_id' => $roomTypeId,
                'rate_plan_id' => $ratePlanId,
                'date_from' => $from,
                'date_to' => $to,
                'status' => 'pending',
                'available_at' => now(),
            ]);
        }
    }
}
