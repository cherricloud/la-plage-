<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Reservation;
use Illuminate\Support\Facades\Http;

class CashfreeTest extends PmsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.payments.gateway' => 'cashfree', 'services.cashfree' => ['env' => 'sandbox', 'app_id' => 'TEST_APP', 'secret_key' => 'cf_secret']]);
    }

    private function hold(): Reservation
    {
        return app(\App\Services\BookingService::class)->create($this->property, $this->bookingPayload(['source' => 'website', 'status' => 'hold']));
    }

    private string $cfStatus = 'SUCCESS';

    private function fakeCashfree(string $paymentStatus = 'SUCCESS'): void
    {
        $this->cfStatus = $paymentStatus;
        Http::fake([
            'sandbox.cashfree.com/pg/orders/*/payments' => fn ($req) => Http::response([['cf_payment_id' => 98765, 'payment_status' => $this->cfStatus, 'payment_amount' => Payment::where('method', 'cashfree')->latest('id')->value('amount')]]),
            'sandbox.cashfree.com/pg/orders/*/refunds' => Http::response(['refund_status' => 'PENDING']),
            'sandbox.cashfree.com/pg/orders' => Http::response(['payment_session_id' => 'session_abc', 'cf_order_id' => 111]),
        ]);
    }

    public function test_website_booking_pays_through_cashfree_and_is_confirmed_only_after_cashfree_says_paid(): void
    {
        $this->fakeCashfree('PENDING');
        $s = ['arrival' => now()->addDays(3)->toDateString(), 'departure' => now()->addDays(5)->toDateString(), 'adults' => 2, 'children' => 0];
        $res = $this->post("/stays/azure-suite/book/{$this->plan->id}", $s + ['first_name' => 'Ravi', 'email' => 'ravi@example.test', 'phone' => '+91 98000 00003']);
        $r = Reservation::firstOrFail();
        $this->get($res->headers->get('Location'))->assertOk()->assertSee('session_abc')->assertSee('sdk.cashfree.com', false);

        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/pg/orders') && $req->header('x-client-id')[0] === 'TEST_APP'
            && $req['customer_details']['customer_phone'] === '9800000003' && $req['order_id'] === $r->code.'-1');

        // Guest comes back but Cashfree says not paid: still a hold
        $this->get("/booking/{$r->code}/return?order_id={$r->code}-1")->assertRedirect("/booking/{$r->code}/pay");
        $this->assertSame('hold', $r->fresh()->status);

        $this->cfStatus = 'SUCCESS';
        $this->get("/booking/{$r->code}/return?order_id={$r->code}-1")->assertRedirect("/booking/{$r->code}");
        $this->assertSame('confirmed', $r->fresh()->status);
        $this->assertEquals(0, $r->fresh()->balance());
    }

    public function test_api_order_needs_the_guests_email_and_verify_checks_with_cashfree(): void
    {
        $this->fakeCashfree();
        $r = $this->hold();

        $this->postJson("/api/v2/public/reservations/{$r->code}/cashfree-order", ['email' => 'wrong@example.test'])->assertNotFound();
        $o = $this->postJson("/api/v2/public/reservations/{$r->code}/cashfree-order", ['email' => 'asha@example.test', 'return_url' => 'https://evil.example/x'])->assertOk();
        $this->assertSame('session_abc', $o->json('payment_session_id'));
        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/pg/orders') && ! str_contains($req['order_meta']['return_url'], 'evil.example'));

        $this->postJson("/api/v2/public/reservations/{$r->code}/cashfree-verify", ['order_id' => 'not-ours'])->assertNotFound();
        $this->postJson("/api/v2/public/reservations/{$r->code}/cashfree-verify", ['order_id' => $o->json('order_id')])->assertOk()->assertJsonPath('paid', true);
    }

    public function test_webhook_signature_is_checked_and_duplicate_webhooks_are_harmless(): void
    {
        $this->fakeCashfree();
        $r = $this->hold();
        app(\App\Services\CashfreeService::class)->createOrder($r);
        $orderId = $r->code.'-1';
        $body = json_encode(['type' => 'PAYMENT_SUCCESS_WEBHOOK', 'data' => ['order' => ['order_id' => $orderId], 'payment' => ['cf_payment_id' => 555, 'payment_status' => 'SUCCESS', 'payment_amount' => (float) $r->fresh()->grand_total]]]);
        $ts = (string) time();
        $sig = base64_encode(hash_hmac('sha256', $ts.$body, 'cf_secret', true));

        $this->call('POST', '/api/v2/webhooks/cashfree', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_WEBHOOK_TIMESTAMP' => $ts, 'HTTP_X_WEBHOOK_SIGNATURE' => 'forged'], $body)->assertStatus(400);
        $this->assertSame('hold', $r->fresh()->status);
        foreach ([1, 2] as $_) {
            $this->call('POST', '/api/v2/webhooks/cashfree', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_WEBHOOK_TIMESTAMP' => $ts, 'HTTP_X_WEBHOOK_SIGNATURE' => $sig], $body)->assertOk();
        }
        $this->assertSame('confirmed', $r->fresh()->status);
        $this->assertSame(1, Payment::where('status', 'captured')->count());
    }

    public function test_manager_refunds_a_cashfree_payment_from_the_booking_screen(): void
    {
        $this->fakeCashfree();
        $r = $this->hold();
        app(\App\Services\CashfreeService::class)->createOrder($r);
        app(\App\Services\CashfreeService::class)->sync($r->code.'-1');
        $p = Payment::where('method', 'cashfree')->firstOrFail();

        $this->actingAs($this->staff('front_desk'))->post("/staff/p/{$this->property->id}/payments/{$p->id}/refund", ['amount' => 500])->assertForbidden();
        $this->actingAs($this->staff('manager'))->post("/staff/p/{$this->property->id}/payments/{$p->id}/refund", ['amount' => 500])->assertSessionHas('ok');
        $this->assertEquals(500, $p->fresh()->refunded_amount);
        $this->assertSame('partially_refunded', $p->fresh()->status);
        Http::assertSent(fn ($req) => str_contains($req->url(), "/orders/{$r->code}-1/refunds") && $req['refund_amount'] == 500);
    }
}
