<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Services\RazorpayService;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(private RazorpayService $razorpay) {}

    /** Step 1: the booking page asks for a Razorpay order, then opens Razorpay Checkout with it. */
    public function order(Request $request, string $code)
    {
        $r = Reservation::where('code', $code)->where('source', 'website')->firstOrFail();
        abort_unless(strtolower($request->input('email', '')) === strtolower((string) $r->guest->email), 404);

        return $this->razorpay->createOrder($r);
    }

    /** Step 2: Checkout's success handler posts Razorpay's three values here. */
    public function verify(Request $request, string $code)
    {
        $data = $request->validate([
            'razorpay_order_id' => 'required|string',
            'razorpay_payment_id' => 'required|string',
            'razorpay_signature' => 'required|string',
        ]);
        $r = Reservation::where('code', $code)->firstOrFail();
        $payment = $r->payments()->where('gateway_order_id', $data['razorpay_order_id'])->firstOrFail();

        if (! $this->razorpay->checkoutSignatureValid($data['razorpay_order_id'], $data['razorpay_payment_id'], $data['razorpay_signature'])) {
            return response()->json(['message' => 'Payment could not be verified.'], 422);
        }
        $r = $this->razorpay->markCaptured($data['razorpay_order_id'], $data['razorpay_payment_id'], (int) round((float) $payment->amount * 100));

        return ['code' => $r->code, 'status' => $r->status, 'paid_total' => $r->paid_total, 'balance' => $r->balance()];
    }

    /** Razorpay → us, signed. Catches payments where the guest closed the page before step 2. */
    public function webhook(Request $request)
    {
        if (! $this->razorpay->webhookSignatureValid($request->getContent(), (string) $request->header('X-Razorpay-Signature'))) {
            return response()->json(['message' => 'Bad signature'], 400);
        }
        if (in_array($request->input('event'), ['payment.captured', 'order.paid'], true)) {
            $p = $request->input('payload.payment.entity');
            if ($p && ! empty($p['order_id'])) {
                $this->razorpay->markCaptured($p['order_id'], $p['id'], (int) $p['amount']);
            }
        }

        return response()->json(['ok' => true]);
    }
}
