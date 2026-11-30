<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Razorpay Orders + Checkout. The browser never decides that a booking is paid:
 * we confirm only after checking Razorpay's signature (checkout callback) or its signed webhook.
 */
class RazorpayService
{
    public function __construct(private BookingService $bookings) {}

    private function http()
    {
        return Http::baseUrl('https://api.razorpay.com/v1')
            ->withBasicAuth((string) config('services.razorpay.key_id'), (string) config('services.razorpay.key_secret'))
            ->acceptJson()->timeout(20);
    }

    /** Create (or reuse) an order for what is still owed on a website hold. */
    public function createOrder(Reservation $r): array
    {
        if (! in_array($r->status, ['hold', 'confirmed'], true) || $r->balance() <= 0) {
            throw ValidationException::withMessages(['reservation' => 'Nothing to pay on this booking.']);
        }
        if ($r->status === 'hold' && $r->hold_expires_at?->isPast()) {
            throw ValidationException::withMessages(['reservation' => 'This hold has expired. Please search again.']);
        }

        $existing = $r->payments()->where('method', 'razorpay')->where('status', 'created')->latest('id')->first();
        if ($existing && (float) $existing->amount === $r->balance()) {
            $orderId = $existing->gateway_order_id;
        } else {
            $res = $this->http()->post('/orders', [
                'amount' => (int) round($r->balance() * 100), // paise
                'currency' => 'INR',
                'receipt' => $r->code,
                'notes' => ['reservation' => $r->code],
            ]);
            if (! $res->successful()) {
                throw new RuntimeException('Razorpay order failed: HTTP '.$res->status());
            }
            $orderId = $res->json('id');
            $r->payments()->create(['method' => 'razorpay', 'status' => 'created', 'amount' => $r->balance(), 'gateway_order_id' => $orderId]);
        }

        return ['key_id' => config('services.razorpay.key_id'), 'order_id' => $orderId, 'amount' => (int) round($r->balance() * 100), 'currency' => 'INR', 'reservation' => $r->code];
    }

    public function checkoutSignatureValid(string $orderId, string $paymentId, string $signature): bool
    {
        $expected = hash_hmac('sha256', $orderId.'|'.$paymentId, (string) config('services.razorpay.key_secret'));

        return hash_equals($expected, $signature);
    }

    public function webhookSignatureValid(string $body, string $signature): bool
    {
        $secret = (string) config('services.razorpay.webhook_secret');

        return $secret !== '' && hash_equals(hash_hmac('sha256', $body, $secret), $signature);
    }

    /** Mark the order paid and confirm the booking. Safe to call twice (callback and webhook both arrive). */
    public function markCaptured(string $orderId, string $paymentId, int $amountPaise): ?Reservation
    {
        return DB::transaction(function () use ($orderId, $paymentId, $amountPaise) {
            $payment = Payment::where('gateway_order_id', $orderId)->lockForUpdate()->first();
            if (! $payment) {
                return null;
            }
            $r = $payment->reservation;
            if ($payment->status !== 'captured') {
                $payment->update(['status' => 'captured', 'gateway_payment_id' => $paymentId, 'amount' => round($amountPaise / 100, 2)]);
                $this->bookings->recalculate($r);
                AuditLog::record('payment.razorpay_captured', $r, null, ['payment_id' => $paymentId, 'amount' => $amountPaise / 100]);
            }
            if ($r->status === 'hold') {
                $this->bookings->confirm($r);
            }

            return $r->fresh();
        });
    }

    public function refund(Payment $payment, float $amount): Payment
    {
        if ($payment->method !== 'razorpay' || ! $payment->gateway_payment_id) {
            throw ValidationException::withMessages(['payment' => 'Only Razorpay payments can be refunded here. Record cash refunds as a negative payment.']);
        }
        $left = (float) $payment->amount - (float) $payment->refunded_amount;
        if ($amount <= 0 || $amount > $left + 0.001) {
            throw ValidationException::withMessages(['amount' => 'At most ₹'.number_format($left, 2).' can be refunded.']);
        }
        $res = $this->http()->post("/payments/{$payment->gateway_payment_id}/refund", ['amount' => (int) round($amount * 100)]);
        if (! $res->successful()) {
            throw new RuntimeException('Razorpay refund failed: HTTP '.$res->status());
        }
        $refunded = round((float) $payment->refunded_amount + $amount, 2);
        $payment->update(['refunded_amount' => $refunded, 'status' => $refunded >= (float) $payment->amount ? 'refunded' : 'partially_refunded']);
        $this->bookings->recalculate($payment->reservation);
        AuditLog::record('payment.refunded', $payment->reservation, null, ['amount' => $amount, 'refund_id' => $res->json('id')]);

        return $payment;
    }
}
