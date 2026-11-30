<?php

namespace Tests\Feature;

use App\Models\IcalFeed;
use App\Models\Reservation;
use App\Services\Ical\IcalSync;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class IcalSyncTest extends PmsTestCase
{
    private function feed(string $channel = 'airbnb'): IcalFeed
    {
        return IcalFeed::create(['property_id' => $this->property->id, 'room_type_id' => $this->type->id, 'channel' => $channel, 'export_token' => Str::random(40), 'import_url' => 'https://www.airbnb.com/calendar/ical/123.ics?s=secret']);
    }

    private function ics(array $events): string
    {
        $out = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n";
        foreach ($events as [$uid, $s, $e]) {
            $out .= "BEGIN:VEVENT\r\nDTSTART;VALUE=DATE:".str_replace('-', '', $s)."\r\nDTEND;VALUE=DATE:".str_replace('-', '', $e)."\r\nUID:{$uid}\r\nSUMMARY:Reserved\r\nEND:VEVENT\r\n";
        }

        return $out."END:VCALENDAR\r\n";
    }

    private function d(int $days): string
    {
        return now('Asia/Kolkata')->addDays($days)->toDateString();
    }

    public function test_import_blocks_dates_then_releases_when_cancelled_on_the_ota(): void
    {
        $feed = $this->feed()->load('property', 'roomType');
        $sync = app(IcalSync::class);

        $r = $sync->import($feed, $this->ics([['abc@airbnb.com', $this->d(5), $this->d(8)], ['old@airbnb.com', $this->d(-10), $this->d(-8)]]));
        $this->assertSame(1, $r['created']);
        $res = Reservation::where('source', 'airbnb')->firstOrFail();
        $this->assertSame('confirmed', $res->status);
        $this->assertSame(0.0, (float) $res->grand_total);
        $this->assertSame(0, app(\App\Services\InventoryService::class)->available($this->type, $this->d(5), $this->d(8)));

        // Same calendar again: nothing new
        $this->assertSame(0, $sync->import($feed, $this->ics([['abc@airbnb.com', $this->d(5), $this->d(8)]]))['created']);

        // Dates changed on Airbnb
        $sync->import($feed, $this->ics([['abc@airbnb.com', $this->d(6), $this->d(9)]]));
        $this->assertSame(1, Reservation::where('status', 'confirmed')->count());
        $this->assertSame($this->d(6), Reservation::where('status', 'confirmed')->first()->arrival->toDateString());

        // Cancelled on Airbnb: dates free again
        $r = $sync->import($feed, $this->ics([]));
        $this->assertSame(1, $r['cancelled']);
        $this->assertSame(1, app(\App\Services\InventoryService::class)->available($this->type, $this->d(6), $this->d(9)));
    }

    public function test_unreadable_calendar_cancels_nothing(): void
    {
        $feed = $this->feed()->load('property', 'roomType');
        app(IcalSync::class)->import($feed, $this->ics([['abc', $this->d(5), $this->d(8)]]));

        $r = app(IcalSync::class)->import($feed, '<html>Login</html>');
        $this->assertNotEmpty($r['errors']);
        $this->assertSame('confirmed', Reservation::first()->status);
        $this->assertNotNull($feed->fresh()->last_error);
    }

    public function test_double_booking_is_reported_not_hidden(): void
    {
        $this->actingAs($this->staff('front_desk'));
        app(\App\Services\BookingService::class)->create($this->property, $this->bookingPayload(['arrival' => $this->d(5), 'departure' => $this->d(7)]));
        $feed = $this->feed()->load('property', 'roomType');

        $r = app(IcalSync::class)->import($feed, $this->ics([['clash', $this->d(6), $this->d(8)]]));
        $this->assertStringContainsString('double booking', $r['errors'][0]);
        $this->assertStringContainsString('double booking', $feed->fresh()->last_error);
    }

    public function test_export_shows_full_nights_but_not_that_otas_own_bookings(): void
    {
        $this->actingAs($this->staff('front_desk'));
        app(\App\Services\BookingService::class)->create($this->property, $this->bookingPayload(['arrival' => $this->d(3), 'departure' => $this->d(5)]));
        $air = $this->feed('airbnb')->load('property', 'roomType');
        $bdc = $this->feed('booking_com')->load('property', 'roomType');
        app(IcalSync::class)->import($air, $this->ics([['a1', $this->d(10), $this->d(12)]]));

        $forAirbnb = $this->get("/ical/{$air->export_token}.ics")->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();
        $this->assertStringContainsString('DTSTART;VALUE=DATE:'.str_replace('-', '', $this->d(3)), $forAirbnb);
        $this->assertStringContainsString('DTEND;VALUE=DATE:'.str_replace('-', '', $this->d(5)), $forAirbnb);
        $this->assertStringNotContainsString(str_replace('-', '', $this->d(10)), $forAirbnb); // Airbnb's own booking

        $forBdc = $this->get("/ical/{$bdc->export_token}.ics")->getContent();
        $this->assertStringContainsString('DTSTART;VALUE=DATE:'.str_replace('-', '', $this->d(10)), $forBdc);

        $this->get('/ical/'.Str::random(40).'.ics')->assertNotFound();
    }

    public function test_channels_screen_creates_links_and_saving_a_link_reads_it(): void
    {
        Http::fake(['airbnb.com/*' => Http::response($this->ics([['x1', $this->d(20), $this->d(22)]]))]);
        $this->actingAs($this->owner());
        $base = "/staff/p/{$this->property->id}/channels";

        $this->get($base)->assertOk()->assertSee('/ical/', false);
        $this->assertSame(4, IcalFeed::count()); // one per OTA for the one listing
        $air = IcalFeed::where('channel', 'airbnb')->first();

        $this->post("$base/ical", ['import' => [$air->id => 'http://insecure.example/cal.ics']])->assertSessionHasErrors();
        $this->post("$base/ical", ['import' => [$air->id => 'https://www.airbnb.com/calendar/ical/1.ics?s=t']])->assertSessionHas('ok');
        $this->assertSame(1, Reservation::where('source', 'airbnb')->count());
        $this->assertNotSame('https://www.airbnb.com/calendar/ical/1.ics?s=t', $air->fresh()->getRawOriginal('import_url')); // encrypted
    }
}
