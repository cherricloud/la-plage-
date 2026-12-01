<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Reservation;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Cashfree Payment Gateway (PG API 2023-08-01).
 * Like Razorpay, the browser never decides a booking is paid: after checkout we ask Cashfree
 * for the order status ourselves, and the signed webhook catches guests who close the page.
 */
class CashfreeService
{
    public const API_VERSION = '2023-08-01';

    public function __construct(private BookingService $bookings) {}

    public function mode(): string
    {
        return config('services.cashfree.env') === 'production' ? 'production' : 'sandbox';
    }

    private function http(): PendingRequest
    {
        $base = $this->mode() === 'production' ? 'https://api.cashfree.com/pg' : 'https://sandbox.cashfree.com/pg';

        return Http::baseUrl($base)->acceptJson()->timeout(20)->withHeaders([
            'x-client-id' => (string) config('services.cashfree.app_id'),
            'x-client-secret' => (string) config('services.cashfree.secret_key'),
            'x-api-version' => self::API_VERSION,
        ]);
    }

    /**
     * Create (or reuse) a Cashfree order for what is still owed.
     * Returns what the browser needs to open Cashfree checkout.
     */
    public function createOrder(Reservation $r, ?string $returnUrl = null): array
    {
        if (! in_array($r->status, ['hold', 'confirmed'], true) || $r->balance() <= 0) {
            throw ValidationException::withMessages(['reservation' => 'Nothing to pay on this booking.']);
        }
        if ($r->status === 'hold' && $r->hold_expires_at?->isPast()) {
            throw ValidationException::withMessages(['reservation' => 'This hold has expired. Please search again.']);
        }
        $r->loadMissing('guest');

        $existing = $r->payments()->where('method', 'cashfree')->where('status', 'created')->latest('id')->first();
        if ($existing && (float) $existing->amount === $r->balance() && ! empty($existing->gateway_payload['payment_session_id'])) {
            return $this->checkoutData($r, $existing);
        }

        // A new order id per attempt: Cashfree refuses to reuse one
        $orderId = $r->code.'-'.($r->payments()->where('method', 'cashfree')->count() + 1);
        $phone = preg_replace('/\D/', '', (string) $r->guest->phone);
        $res = $this->http()->post('/orders', [
            'order_id' => $orderId,
            'order_amount' => round($r->balance(), 2),
            'order_currency' => 'INR',
            'customer_details' => [
                'customer_id' => 'guest-'.$r->guest->id,
                'customer_name' => $r->guest->fullName(),
                'customer_email' => $r->guest->email,
                'customer_phone' => strlen($phone) > 10 ? substr($phone, -10) : $phone,
            ],
            'order_meta' => [
                'return_url' => ($returnUrl ?? route('book.return', $r->code)).(str_contains($returnUrl ?? '', '?') ? '&' : '?').'order_id={order_id}',
                'notify_url' => url('/api/v2/webhooks/cashfree'),
            ],
            'order_note' => 'Booking '.$r->code,
        ]);
        if (! $res->successful()) {
            throw new RuntimeException('Cashfree order failed: HTTP '.$res->status().' '.substr($res->body(), 0, 200));
        }
        $payment = $r->payments()->create([
            'method' => 'cashfree', 'status' => 'created', 'amount' => $r->balance(),
            'gateway_order_id' => $orderId,
            'gateway_payload' => ['payment_session_id' => $res->json('payment_session_id'), 'cf_order_id' => $res->json('cf_order_id')],
        ]);

        return $this->checkoutData($r, $payment);
    }

    private function checkoutData(Reservation $r, Payment $p): array
    {
        return [
            'gateway' => 'cashfree',
            'mode' => $this->mode(),
            'order_id' => $p->gateway_order_id,
            'payment_session_id' => $p->gateway_payload['payment_session_id'],
            'amount' => (float) $p->amount,
            'currency' => 'INR',
            'reservation' => $r->code,
        ];
    }

    /** Ask Cashfree whether the order is paid; confirm the booking if it is. */
    public function sync(string $orderId): ?Reservation
    {
        $res = $this->http()->get('/orders/'.rawurlencode($orderId).'/payments');
        if (! $res->successful()) {
            throw new RuntimeException('Cashfree status check failed: HTTP '.$res->status());
        }
        $paid = collect($res->json())->first(fn ($p) => ($p['payment_status'] ?? null) === 'SUCCESS');

        return $paid ? $this->markPaid($orderId, (string) $paid['cf_payment_id'], (float) $paid['payment_amount']) : null;
    }

    /** Cashfree signs webhooks with base64(HMAC-SHA256(timestamp + raw body, secret key)). */
    public function webhookSignatureValid(string $body, string $timestamp, string $signature): bool
    {
        $secret = (string) config('services.cashfree.secret_key');
        if ($secret === '' || $signature === '' || $timestamp === '') {
            return false;
        }

        return hash_equals(base64_encode(hash_hmac('sha256', $timestamp.$body, $secret, true)), $signature);
    }

    /** Mark paid and confirm. Safe to call twice (return page and webhook both arrive). */
    public function markPaid(string $orderId, string $cfPaymentId, float $amount): ?Reservation
    {
        return DB::transaction(function () use ($orderId, $cfPaymentId, $amount) {
            $payment = Payment::where('gateway_order_id', $orderId)->where('method', 'cashfree')->lockForUpdate()->first();
            if (! $payment) {
                return null;
            }
            $r = $payment->reservation;
            if ($payment->status !== 'captured') {
                $payment->update(['status' => 'captured', 'gateway_payment_id' => $cfPaymentId, 'amount' => round($amount, 2)]);
                $this->bookings->recalculate($r);
                AuditLog::record('payment.cashfree_paid', $r, null, ['cf_payment_id' => $cfPaymentId, 'amount' => $amount]);
            }
            if ($r->status === 'hold') {
                $this->bookings->confirm($r);
            }

            return $r->fresh();
        });
    }

    public function refund(Payment $payment, float $amount): Payment
    {
        $left = (float) $payment->amount - (float) $payment->refunded_amount;
        if ($payment->status === 'created' || $amount <= 0 || $amount > $left + 0.001) {
            throw ValidationException::withMessages(['amount' => 'At most ₹'.number_format(max(0, $left), 2).' can be refunded.']);
        }
        $refundId = 'rf-'.$payment->id.'-'.now()->format('YmdHis');
        $res = $this->http()->post('/orders/'.rawurlencode($payment->gateway_order_id).'/refunds', [
            'refund_amount' => round($amount, 2), 'refund_id' => $refundId, 'refund_note' => 'La Plage refund',
        ]);
        if (! $res->successful()) {
            throw new RuntimeException('Cashfree refund failed: HTTP '.$res->status().' '.substr($res->body(), 0, 200));
        }
        $refunded = round((float) $payment->refunded_amount + $amount, 2);
        $payment->update(['refunded_amount' => $refunded, 'status' => $refunded >= (float) $payment->amount ? 'refunded' : 'partially_refunded']);
        $this->bookings->recalculate($payment->reservation);
        AuditLog::record('payment.refunded', $payment->reservation, null, ['amount' => $amount, 'refund_id' => $refundId, 'gateway' => 'cashfree']);

        return $payment;
    }
}
