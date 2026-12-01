<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Services\CashfreeService;
use Illuminate\Http\Request;

class CashfreeController extends Controller
{
    public function __construct(private CashfreeService $cashfree) {}

    /** The laplage.in booking page asks for a Cashfree order, then opens Cashfree checkout with payment_session_id. */
    public function order(Request $request, string $code)
    {
        $data = $request->validate(['email' => 'required|email', 'return_url' => 'nullable|url:https|max:300']);
        $r = Reservation::where('code', $code)->where('source', 'website')->with('guest')->firstOrFail();
        abort_unless(strtolower($data['email']) === strtolower((string) $r->guest->email), 404);
        // Only send guests back to our own sites
        $return = $data['return_url'] ?? null;
        if ($return && ! in_array(parse_url($return, PHP_URL_HOST), ['laplage.in', 'www.laplage.in', parse_url(url('/'), PHP_URL_HOST)], true)) {
            $return = null;
        }

        return $this->cashfree->createOrder($r, $return);
    }

    /** After checkout: we ask Cashfree ourselves; nothing the browser says counts as paid. */
    public function verify(Request $request, string $code)
    {
        $r = Reservation::where('code', $code)->firstOrFail();
        $orderId = (string) $request->validate(['order_id' => 'required|string|max:60'])['order_id'];
        abort_unless($r->payments()->where('method', 'cashfree')->where('gateway_order_id', $orderId)->exists(), 404);
        $this->cashfree->sync($orderId);
        $r->refresh();

        return ['code' => $r->code, 'status' => $r->status, 'paid' => $r->status !== 'hold', 'paid_total' => $r->paid_total, 'balance' => $r->balance()];
    }

    public function webhook(Request $request)
    {
        $ok = $this->cashfree->webhookSignatureValid($request->getContent(), (string) $request->header('x-webhook-timestamp'), (string) $request->header('x-webhook-signature'));
        if (! $ok) {
            return response()->json(['message' => 'Bad signature'], 400);
        }
        if ($request->input('type') === 'PAYMENT_SUCCESS_WEBHOOK' && $request->input('data.payment.payment_status') === 'SUCCESS') {
            $this->cashfree->markPaid((string) $request->input('data.order.order_id'), (string) $request->input('data.payment.cf_payment_id'), (float) $request->input('data.payment.payment_amount'));
        }

        return response()->json(['ok' => true]);
    }
}
