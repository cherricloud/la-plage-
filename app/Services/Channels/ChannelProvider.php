<?php

namespace App\Services\Channels;

use App\Models\ChannelConnection;

/**
 * One adapter per channel manager. The rest of the app only talks to this interface,
 * so switching between Channex and Aiosell does not touch the PMS or booking engine.
 */
interface ChannelProvider
{
    /** @param array<int, array{external_room_type_id:string, date:string, availability:int}> $values */
    public function pushAvailability(ChannelConnection $c, array $values): void;

    /** @param array<int, array{external_rate_plan_id:string, date:string, rate:float, min_stay:int, closed_to_arrival:bool, closed_to_departure:bool, stop_sell:bool}> $values */
    public function pushRates(ChannelConnection $c, array $values): void;

    /**
     * New, changed or cancelled OTA bookings not yet acknowledged, in our own shape:
     * [revision_id, external_id, ota, status(new|modified|cancelled), external_room_type_id,
     *  external_rate_plan_id, arrival, departure, adults, children, nightly_prices, guest{...}]
     *
     * @return array<int, array<string, mixed>>
     */
    public function pullBookings(ChannelConnection $c): array;

    /** @return array{properties: array<string,string>, room_types: array<string,string>, rate_plans: array<string,string>} */
    public function catalog(ChannelConnection $c): array;

    public function acknowledge(ChannelConnection $c, string $revisionId): void;
}
