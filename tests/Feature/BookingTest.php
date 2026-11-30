<?php

namespace Tests\Feature;

use App\Exceptions\NoAvailability;
use App\Models\ChannelConnection;
use App\Models\ChannelOutbox;
use App\Models\DailyRate;
use App\Models\Inventory;
use App\Services\BookingService;
use Illuminate\Validation\ValidationException;

class BookingTest extends PmsTestCase
{
    public function test_booking_takes_the_room_and_prices_with_gst(): void
    {
        $r = app(BookingService::class)->create($this->property, $this->bookingPayload());

        $this->assertSame('confirmed', $r->status);
        $this->assertEquals(14000, (float) $r->room_total);      // 2 nights x 7,000
        $this->assertEquals(700, (float) $r->tax_total);         // 5% slab
        $this->assertEquals(14700, (float) $r->grand_total);
        $this->assertSame(1, (int) Inventory::where('room_type_id', $this->type->id)->sum('sold') / 2);
    }

    public function test_the_last_room_cannot_be_sold_twice(): void
    {
        $svc = app(BookingService::class);
        $svc->create($this->property, $this->bookingPayload());

        $this->expectException(NoAvailability::class);
        $svc->create($this->property, $this->bookingPayload([
            'arrival' => now()->addDays(11)->toDateString(), 'departure' => now()->addDays(13)->toDateString(),
            'guest' => ['phone' => '9800000002', 'email' => 'b@example.test'],
        ]));
    }

    public function test_cancelling_gives_the_room_back(): void
    {
        $svc = app(BookingService::class);
        $r = $svc->create($this->property, $this->bookingPayload());
        $svc->cancel($r, 'Changed plans');

        $this->assertSame(0, (int) Inventory::where('room_type_id', $this->type->id)->sum('sold'));
        $this->assertNotNull($svc->create($this->property, $this->bookingPayload(['guest' => ['email' => 'c@example.test']])));
    }

    public function test_the_same_ota_booking_is_saved_once(): void
    {
        $svc = app(BookingService::class);
        $payload = $this->bookingPayload(['source' => 'airbnb', 'external_id' => 'HMABC123', 'nightly_prices' => [
            now()->addDays(10)->toDateString() => 7200, now()->addDays(11)->toDateString() => 7200,
        ]]);
        $a = $svc->create($this->property, $payload);
        $b = $svc->create($this->property, $payload);

        $this->assertSame($a->id, $b->id);
        $this->assertEquals(14400, (float) $a->room_total);
    }

    public function test_price_above_7500_a_night_uses_the_18_percent_slab(): void
    {
        DailyRate::create(['rate_plan_id' => $this->plan->id, 'date' => now()->addDays(10)->toDateString(), 'price' => 9000]);
        $r = app(BookingService::class)->create($this->property, $this->bookingPayload());

        // 9,000 at 18% + 7,000 at 5%
        $this->assertEquals(1620 + 350, (float) $r->tax_total);
    }

    public function test_derived_plan_and_extra_adult_pricing(): void
    {
        $nrf = $this->type->ratePlans()->create(['property_id' => $this->property->id, 'name' => 'Non-refundable', 'code' => 'NRF', 'parent_rate_plan_id' => $this->plan->id, 'derive_type' => 'percent', 'derive_value' => -10]);
        $r = app(BookingService::class)->create($this->property, $this->bookingPayload(['rate_plan_id' => $nrf->id, 'adults' => 3]));

        // (7,000 - 10% + 1,000 extra adult) x 2 nights
        $this->assertEquals((6300 + 1000) * 2, (float) $r->room_total);
    }

    public function test_min_stay_and_stop_sell_are_enforced_for_direct_bookings(): void
    {
        DailyRate::create(['rate_plan_id' => $this->plan->id, 'date' => now()->addDays(10)->toDateString(), 'min_stay' => 3]);

        $this->expectException(ValidationException::class);
        app(BookingService::class)->create($this->property, $this->bookingPayload());
    }

    public function test_bookings_queue_an_availability_update_for_live_channels(): void
    {
        ChannelConnection::create(['property_id' => $this->property->id, 'provider' => 'channex', 'status' => 'live']);
        app(BookingService::class)->create($this->property, $this->bookingPayload());

        $this->assertSame(1, ChannelOutbox::where('kind', 'availability')->count());
    }

    public function test_website_holds_expire_and_release_rooms(): void
    {
        $svc = app(BookingService::class);
        $r = $svc->create($this->property, $this->bookingPayload(['source' => 'website', 'status' => 'hold']));
        $r->update(['hold_expires_at' => now()->subMinute()]);

        $this->assertSame(1, $svc->expireHolds());
        $this->assertSame('cancelled', $r->fresh()->status);
        $this->assertSame(0, (int) Inventory::sum('sold'));
    }
}
