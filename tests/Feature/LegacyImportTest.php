<?php

namespace Tests\Feature;

use App\Models\DailyRate;
use App\Models\Inventory;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Services\Legacy\LegacyImporter;
use Carbon\CarbonImmutable;

class LegacyImportTest extends PmsTestCase
{
    public function test_imports_listings_prices_blocks_and_bookings_and_can_run_twice(): void
    {
        $d = fn (int $n) => CarbonImmutable::now('Asia/Kolkata')->addDays($n)->toDateString();
        $rooms = [
            // flat columns, as the live API returns them
            ['id' => '69c3e0f925ee8369ad7f6793', 'property_id' => 'p1', 'room_title' => 'Azure Suite – Jacuzzi & Waterfall Bedroom', 'room_description' => 'Ultra luxury by Rock Beach', 'weekday_price' => '8000', 'weekend_price' => '9500', 'max_guests' => 4, 'extra_guest_charge' => 1000, 'extra_guest_threshold' => 2, 'total_rooms' => 1, 'is_active' => 1, 'status' => 'approved'],
            // JSON data column, as in the older schema
            ['id' => '69c3e58ab983e647a1311d31', 'propertyId' => 'p2', 'data' => json_encode(['room_title' => 'Bloom | White Town-Beach 2 min-Garden | By La Plage', 'price_per_night' => 6500, 'max_guests' => 4, 'is_active' => true])],
        ];
        $calendar = [
            ['room_type_id' => '69c3e0f925ee8369ad7f6793', 'date' => $d(20), 'dynamic_price' => '12000', 'blocked_by_host' => 0, 'status' => 'available', 'is_available' => 1],
            ['room_type_id' => '69c3e0f925ee8369ad7f6793', 'date' => $d(21), 'dynamic_price' => null, 'blocked_by_host' => 1, 'status' => 'blocked', 'is_available' => 0],
            ['room_type_id' => '69c3e0f925ee8369ad7f6793', 'date' => $d(-3), 'blocked_by_host' => 1],
        ];
        $bookings = [
            ['booking_code' => 'LPABC123', 'room_type_id' => '69c3e58ab983e647a1311d31', 'guest_name' => 'Meera Iyer', 'guest_email' => 'meera@example.test', 'guest_phone' => '9800000009', 'check_in' => $d(30), 'check_out' => $d(32), 'num_guests' => 2, 'base_amount' => 13000, 'amount_paid' => 5000, 'booking_status' => 'confirmed'],
            ['booking_code' => 'LPOLD', 'room_type_id' => '69c3e58ab983e647a1311d31', 'check_in' => $d(-10), 'check_out' => $d(-8), 'booking_status' => 'confirmed'],
            ['booking_code' => 'LPPEND', 'room_type_id' => '69c3e58ab983e647a1311d31', 'check_in' => $d(40), 'check_out' => $d(41), 'booking_status' => 'pending'],
        ];

        foreach ([1, 2] as $run) {
            $imp = app(LegacyImporter::class);
            $imp->importRoomTypes($rooms);
            $imp->importAvailability($calendar);
            $imp->importBookings($bookings);
        }

        $azure = RoomType::where('legacy_id', '69c3e0f925ee8369ad7f6793')->firstOrFail();
        $this->assertSame('Azure Suite', $azure->property->name);
        $this->assertEquals(8000, (float) $azure->base_price);
        $this->assertSame('azure-suite-jacuzzi-waterfall-bedroom', $azure->slug);
        $plan = $azure->ratePlans()->first();
        $this->assertEquals(12000, (float) DailyRate::where('rate_plan_id', $plan->id)->where('date', $d(20))->value('price'));
        $nextFriday = CarbonImmutable::now('Asia/Kolkata')->next(CarbonImmutable::FRIDAY)->toDateString();
        $this->assertEquals(9500, (float) DailyRate::where('rate_plan_id', $plan->id)->where('date', $nextFriday)->value('price'));
        $this->assertSame(1, (int) Inventory::where('room_type_id', $azure->id)->where('date', $d(21))->value('blocked'));

        $this->assertSame(1, Reservation::count()); // only the future confirmed one, once
        $r = Reservation::sole();
        $this->assertSame('legacy:LPABC123', $r->external_id);
        $this->assertEquals(13000, (float) $r->room_total);
        $this->assertEquals(5000, (float) $r->paid_total);
        $this->assertSame('Meera', $r->guest->first_name);

        $this->get('/roomdetails?id=69c3e0f925ee8369ad7f6793')->assertRedirect('/stays/azure-suite-jacuzzi-waterfall-bedroom');
    }
}
