<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Property;
use App\Services\InvoiceService;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\Sanctum;

class FrontDeskApiTest extends PmsTestCase
{
    public function test_login_lists_only_the_users_properties(): void
    {
        $other = Property::create(['name' => 'Bloom', 'slug' => 'bloom']);
        $u = $this->staff('front_desk');

        $res = $this->postJson('/api/v2/auth/login', ['email' => $u->email, 'password' => 'secret-pass'])->assertOk();
        $this->assertCount(1, $res->json('properties'));
        $this->assertSame('front_desk', $res->json('properties.0.role'));
        $this->assertNotContains($other->id, array_column($res->json('properties'), 'id'));
    }

    public function test_staff_cannot_open_another_property(): void
    {
        $other = Property::create(['name' => 'Bloom', 'slug' => 'bloom']);
        Sanctum::actingAs($this->staff('manager'));

        $this->getJson("/api/v2/properties/{$other->id}/reservations")->assertForbidden();
        $this->getJson("/api/v2/properties/{$this->property->id}/reservations")->assertOk();
    }

    public function test_housekeeping_cannot_see_reservations_or_change_rates(): void
    {
        Sanctum::actingAs($this->staff('housekeeping'));

        $this->postJson("/api/v2/properties/{$this->property->id}/reservations", $this->bookingPayload())->assertForbidden();
        $this->putJson("/api/v2/properties/{$this->property->id}/calendar", ['from' => now()->toDateString(), 'to' => now()->toDateString(), 'rate_plan_id' => $this->plan->id, 'price' => 1])->assertForbidden();
        $this->getJson("/api/v2/properties/{$this->property->id}/housekeeping")->assertOk();
    }

    public function test_full_stay_front_desk_flow(): void
    {
        Sanctum::actingAs($this->staff('front_desk'));
        $base = "/api/v2/properties/{$this->property->id}";
        $payload = $this->bookingPayload(['arrival' => now()->toDateString(), 'departure' => now()->addDays(2)->toDateString()]);

        $id = $this->postJson("$base/reservations", $payload)->assertCreated()->json('id');
        $room = $this->type->rooms()->first();

        $this->postJson("$base/reservations/$id/check-in", ['room_id' => $room->id, 'id_type' => 'aadhaar', 'id_number' => '1234 5678 9012'])->assertOk()->assertJsonPath('status', 'checked_in');
        $this->postJson("$base/reservations/$id/charges", ['type' => 'food', 'description' => 'Breakfast', 'quantity' => 2, 'unit_price' => 300, 'gst_rate' => 5])->assertCreated();
        $this->postJson("$base/reservations/$id/check-out")->assertStatus(422); // balance due

        $balance = $this->getJson("$base/reservations/$id")->json('grand_total');
        $this->postJson("$base/reservations/$id/payments", ['method' => 'upi', 'amount' => $balance, 'reference' => 'UPI123'])->assertCreated();
        $inv = $this->postJson("$base/reservations/$id/invoices")->assertCreated();
        $this->assertEquals($balance, $inv->json('grand_total'));
        $this->postJson("$base/reservations/$id/check-out")->assertOk()->assertJsonPath('status', 'checked_out');
        $this->assertSame('dirty', $room->fresh()->housekeeping_status);
        $this->assertStringNotContainsString('1234', json_encode($this->getJson("$base/reservations/$id")->json('guest')));
    }

    public function test_foreign_guest_needs_passport_details_for_form_c(): void
    {
        Sanctum::actingAs($this->staff('front_desk'));
        $base = "/api/v2/properties/{$this->property->id}";
        $id = $this->postJson("$base/reservations", $this->bookingPayload(['guest' => ['nationality' => 'FR', 'email' => 'f@example.test']]))->json('id');

        $this->postJson("$base/reservations/$id/check-in", ['room_id' => $this->type->rooms()->first()->id])->assertStatus(422)->assertJsonValidationErrors('passport_details');
    }

    public function test_invoice_numbers_are_sequential_and_fit_16_characters(): void
    {
        $svc = app(InvoiceService::class);
        $d = CarbonImmutable::parse('2026-11-30');
        $a = $svc->nextNumber('34ABCDE1234F1Z5', 'LPAZ', 'invoice', $d);
        $b = $svc->nextNumber('34ABCDE1234F1Z5', 'LPAZ', 'invoice', $d);
        $c = $svc->nextNumber('34ABCDE1234F1Z5', 'LPAZ', 'invoice', CarbonImmutable::parse('2027-04-01'));

        $this->assertSame('LPAZ/26-27/00001', $a);
        $this->assertSame('LPAZ/26-27/00002', $b);
        $this->assertSame('LPAZ/27-28/00001', $c);
        $this->assertLessThanOrEqual(16, strlen($a));
    }

    public function test_credit_note_reverses_an_invoice(): void
    {
        Sanctum::actingAs($this->owner());
        $base = "/api/v2/properties/{$this->property->id}";
        $id = $this->postJson("$base/reservations", $this->bookingPayload())->json('id');
        $invId = $this->postJson("$base/reservations/$id/invoices")->json('id');

        $credit = $this->postJson("$base/invoices/$invId/credit-note")->assertCreated();
        $this->assertSame('credit', $credit->json('doc_type'));
        $this->assertStringEndsWith('/00001', $credit->json('number'));
        $this->assertSame(2, Invoice::count());
    }

    public function test_bulk_calendar_update_sets_weekend_prices(): void
    {
        Sanctum::actingAs($this->staff('manager'));
        $base = "/api/v2/properties/{$this->property->id}";
        $from = now()->addDays(1)->startOfWeek()->addWeek();

        $this->putJson("$base/calendar", ['from' => $from->toDateString(), 'to' => $from->copy()->addDays(13)->toDateString(), 'weekdays' => [0, 6], 'rate_plan_id' => $this->plan->id, 'price' => 9500, 'min_stay' => 2])
            ->assertOk()->assertJsonPath('updated_nights', 4);

        $grid = $this->getJson("$base/calendar?from={$from->toDateString()}&to={$from->copy()->addDays(7)->toDateString()}")->assertOk()->json();
        $days = $grid[0]['rate_plans'][0]['days'];
        $this->assertEquals(9500, $days[$from->copy()->addDays(5)->toDateString()]['price']); // Saturday
        $this->assertEquals(7000, $days[$from->toDateString()]['price']);                     // Monday
    }

    public function test_public_search_and_hold(): void
    {
        $q = http_build_query(['arrival' => now()->addDays(5)->toDateString(), 'departure' => now()->addDays(7)->toDateString(), 'adults' => 2]);
        $res = $this->getJson("/api/v2/public/search?$q")->assertOk();
        $this->assertSame('Azure Suite', $res->json('results.0.room_type.name'));
        $this->assertEquals(14000, $res->json('results.0.offers.0.total'));

        $this->postJson('/api/v2/public/properties/azure/hold', $this->bookingPayload([
            'arrival' => now()->addDays(5)->toDateString(), 'departure' => now()->addDays(7)->toDateString(),
        ]))->assertCreated()->assertJsonPath('status', 'hold');

        $this->assertCount(0, $this->getJson("/api/v2/public/search?$q")->json('results'));
    }
}
