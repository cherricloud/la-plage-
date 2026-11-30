<?php

namespace Tests\Feature;

use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

class RazorpayTest extends PmsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.razorpay' => ['key_id' => 'rzp_test_x', 'key_secret' => 'sek', 'webhook_secret' => 'whsek']]);
        Http::fake([
            'api.razorpay.com/v1/orders' => Http::response(['id' => 'order_TEST1'], 200),
            'api.razorpay.com/v1/payments/*/refund' => Http::response(['id' => 'rfnd_1'], 200),
        ]);
    }

    private function hold(): string
    {
        return $this->postJson('/api/v2/public/properties/azure/hold', $this->bookingPayload())->assertCreated()->json('code');
    }

    public function test_paid_hold_becomes_confirmed_after_signature_check(): void
    {
        $code = $this->hold();
        $order = $this->postJson("/api/v2/public/reservations/$code/razorpay-order", ['email' => 'asha@example.test'])->assertOk();
        $this->assertSame(1470000, $order->json('amount')); // ₹14,700 in paise

        $this->postJson("/api/v2/public/reservations/$code/razorpay-verify", ['razorpay_order_id' => 'order_TEST1', 'razorpay_payment_id' => 'pay_1', 'razorpay_signature' => 'forged'])->assertStatus(422);

        $sig = hash_hmac('sha256', 'order_TEST1|pay_1', 'sek');
        $this->postJson("/api/v2/public/reservations/$code/razorpay-verify", ['razorpay_order_id' => 'order_TEST1', 'razorpay_payment_id' => 'pay_1', 'razorpay_signature' => $sig])
            ->assertOk()->assertJsonPath('status', 'confirmed')->assertJsonPath('balance', 0);
    }

    public function test_webhook_confirms_when_guest_closed_the_page(): void
    {
        $code = $this->hold();
        $this->postJson("/api/v2/public/reservations/$code/razorpay-order", ['email' => 'asha@example.test'])->assertOk();

        $body = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_2', 'order_id' => 'order_TEST1', 'amount' => 1470000]]]]);
        $this->call('POST', '/api/v2/webhooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => 'nope'], $body)->assertStatus(400);
        $this->call('POST', '/api/v2/webhooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'whsek')], $body)->assertOk();
        // Sent twice by Razorpay: still one captured payment
        $this->call('POST', '/api/v2/webhooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'whsek')], $body)->assertOk();

        $p = Payment::sole();
        $this->assertSame('captured', $p->status);
        $this->assertSame('confirmed', $p->reservation->status);
        $this->assertEquals(14700, (float) $p->reservation->paid_total);
    }

    public function test_order_needs_the_guests_email(): void
    {
        $code = $this->hold();
        $this->postJson("/api/v2/public/reservations/$code/razorpay-order", ['email' => 'someone@else.test'])->assertNotFound();
    }

    public function test_manager_can_refund_part_of_a_payment(): void
    {
        $code = $this->hold();
        $this->postJson("/api/v2/public/reservations/$code/razorpay-order", ['email' => 'asha@example.test']);
        app(\App\Services\RazorpayService::class)->markCaptured('order_TEST1', 'pay_3', 1470000);
        $p = Payment::sole();

        Sanctum::actingAs($this->staff('front_desk'));
        $this->postJson("/api/v2/properties/{$this->property->id}/payments/{$p->id}/refund", ['amount' => 5000])->assertForbidden();

        Sanctum::actingAs($this->staff('manager'));
        $this->postJson("/api/v2/properties/{$this->property->id}/payments/{$p->id}/refund", ['amount' => 20000])->assertStatus(422);
        $this->postJson("/api/v2/properties/{$this->property->id}/payments/{$p->id}/refund", ['amount' => 5000])->assertOk()->assertJsonPath('status', 'partially_refunded');
        $this->assertEquals(9700, (float) $p->reservation->fresh()->paid_total);
    }
}
