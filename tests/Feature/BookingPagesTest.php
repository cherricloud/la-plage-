<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;

class BookingPagesTest extends PmsTestCase
{
    public function test_search_page_lists_free_stays_with_prices(): void
    {
        $q = ['arrival' => now()->addDays(3)->toDateString(), 'departure' => now()->addDays(5)->toDateString(), 'adults' => 2];
        $this->get('/book?'.http_build_query($q))->assertOk()->assertSee('Azure Suite')->assertSee('₹14,000', false);
    }

    public function test_stay_page_has_its_own_canonical_and_old_links_redirect(): void
    {
        $this->type->update(['legacy_id' => '69c3e0f925ee8369ad7f6793']);
        $this->get('/stays/azure-suite')->assertOk()->assertSee('<link rel="canonical" href="'.url('/stays/azure-suite').'">', false);
        $this->get('/roomdetails?id=69c3e0f925ee8369ad7f6793')->assertStatus(301)->assertRedirect('/stays/azure-suite');
    }

    public function test_guest_can_hold_and_reach_the_payment_page(): void
    {
        config(['services.payments.gateway' => 'razorpay', 'services.razorpay' => ['key_id' => 'rzp_test_x', 'key_secret' => 'sek', 'webhook_secret' => 'w']]);
        Http::fake(['api.razorpay.com/*' => Http::response(['id' => 'order_P1'])]);
        $s = ['arrival' => now()->addDays(3)->toDateString(), 'departure' => now()->addDays(5)->toDateString(), 'adults' => 2, 'children' => 0];

        $this->get("/stays/azure-suite/book/{$this->plan->id}?".http_build_query($s))->assertOk()->assertSee('Your details');
        $res = $this->post("/stays/azure-suite/book/{$this->plan->id}", $s + ['first_name' => 'Ravi', 'email' => 'ravi@example.test', 'phone' => '+91 98000 00003']);
        $res->assertRedirect();
        $this->get($res->headers->get('Location'))->assertOk()->assertSee('Pay ₹14,700.00', false)->assertSee('order_P1');
    }

    public function test_someone_else_cannot_open_a_booking_page(): void
    {
        $r = app(\App\Services\BookingService::class)->create($this->property, $this->bookingPayload(['source' => 'website', 'status' => 'hold']));
        $this->get("/booking/{$r->code}")->assertNotFound();
    }
}
