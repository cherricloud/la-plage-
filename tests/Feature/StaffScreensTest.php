<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Property;
use App\Models\Reservation;

class StaffScreensTest extends PmsTestCase
{
    public function test_login_redirects_to_first_property_and_wrong_password_fails(): void
    {
        $u = $this->staff('front_desk');

        $this->get('/staff')->assertRedirect('/staff/login');
        $this->post('/staff/login', ['email' => $u->email, 'password' => 'nope'])->assertSessionHasErrors('email');
        $this->post('/staff/login', ['email' => strtoupper($u->email), 'password' => 'secret-pass'])->assertRedirect('/staff');
        $this->get('/staff')->assertRedirect("/staff/p/{$this->property->id}");
        $this->get("/staff/p/{$this->property->id}")->assertOk()->assertSee('Arriving today');
    }

    public function test_inactive_user_cannot_sign_in(): void
    {
        $u = $this->staff('manager');
        $u->update(['is_active' => false]);

        $this->post('/staff/login', ['email' => $u->email, 'password' => 'secret-pass'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_full_stay_through_the_screens(): void
    {
        $this->actingAs($this->staff('front_desk'));
        $base = "/staff/p/{$this->property->id}";

        $this->get("$base/reservations/new")->assertOk()->assertSee('Azure Suite');
        $this->post("$base/reservations", [
            'rate_plan_id' => $this->plan->id, 'arrival' => now('Asia/Kolkata')->toDateString(), 'departure' => now('Asia/Kolkata')->addDays(2)->toDateString(),
            'adults' => 2, 'source' => 'phone', 'guest' => ['first_name' => 'Asha', 'phone' => '9800000001'],
        ])->assertRedirect();
        $r = Reservation::firstOrFail();

        $this->get("$base")->assertSee($r->code);
        $this->get("$base/reservations?search=Asha")->assertSee($r->code);
        $this->get("$base/reservations/{$r->id}")->assertOk()->assertSee('Check in');

        $room = $this->type->rooms()->first();
        $this->post("$base/reservations/{$r->id}/check-in", ['room_id' => $room->id, 'id_type' => 'aadhaar', 'id_number' => '1234'])->assertSessionHas('ok');
        $this->post("$base/reservations/{$r->id}/charge", ['type' => 'food', 'description' => 'Dinner', 'quantity' => 1, 'unit_price' => 500, 'gst_rate' => 5])->assertSessionHas('ok');
        $this->post("$base/reservations/{$r->id}/check-out")->assertSessionHasErrors('balance');

        $this->post("$base/reservations/{$r->id}/payment", ['method' => 'upi', 'amount' => $r->fresh()->grand_total])->assertSessionHas('ok');
        $this->post("$base/reservations/{$r->id}/invoice")->assertSessionHas('ok');
        $inv = Invoice::firstOrFail();
        $this->get("$base/invoices/{$inv->id}")->assertOk()->assertSee($inv->number)->assertSee('Tax invoice');

        $this->post("$base/reservations/{$r->id}/check-out")->assertSessionHas('ok');
        $this->assertSame('checked_out', $r->fresh()->status);
        $this->get("$base/housekeeping")->assertOk()->assertSee('dirty');
    }

    public function test_sold_out_shows_a_message_not_an_error_page(): void
    {
        $this->actingAs($this->staff('front_desk'));
        $base = "/staff/p/{$this->property->id}";
        $stay = ['rate_plan_id' => $this->plan->id, 'arrival' => now()->addDays(3)->toDateString(), 'departure' => now()->addDays(4)->toDateString(), 'adults' => 2, 'source' => 'phone', 'guest' => ['first_name' => 'A', 'phone' => '1']];

        $this->post("$base/reservations", $stay)->assertRedirect();
        $this->from("$base/reservations/new")->post("$base/reservations", $stay)->assertRedirect("$base/reservations/new")->assertSessionHasErrors('availability');
    }

    public function test_manager_changes_rates_and_front_desk_cannot(): void
    {
        $base = "/staff/p/{$this->property->id}";
        $day = now()->addDays(5)->toDateString();
        $change = ['from' => $day, 'to' => $day, 'rate_plan_id' => $this->plan->id, 'price' => 9100, 'min_stay' => '', 'stop_sell' => ''];

        $this->actingAs($this->staff('front_desk'))->post("$base/calendar", $change)->assertForbidden();

        $this->actingAs($this->staff('manager'));
        $this->post("$base/calendar", $change)->assertSessionHas('ok');
        $this->get("$base/calendar?from=$day")->assertOk()->assertSee('₹9,100');
    }

    public function test_staff_cannot_open_another_propertys_screens(): void
    {
        $other = Property::create(['name' => 'Bloom', 'slug' => 'bloom']);
        $this->actingAs($this->staff('manager'));

        $this->get("/staff/p/{$other->id}")->assertForbidden();
        $this->get("/staff/p/{$other->id}/reservations")->assertForbidden();
    }

    public function test_housekeeping_role_sees_only_housekeeping(): void
    {
        $this->actingAs($this->staff('housekeeping'));
        $base = "/staff/p/{$this->property->id}";
        $room = $this->type->rooms()->first();

        $this->get("$base/reservations/new")->assertForbidden();
        $this->post("$base/rooms/{$room->id}", ['housekeeping_status' => 'out_of_order', 'notes' => 'AC leak'])->assertSessionHas('ok');
        $this->assertSame('out_of_order', $room->fresh()->housekeeping_status);
    }
}
