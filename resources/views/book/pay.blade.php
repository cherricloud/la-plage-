@extends('layout')
@section('title', 'Pay')
@section('noindex', true)
@php($line = $r->rooms->first())
@section('content')
<div class="stay">
<section class="card">
  <h1>Pay ₹{{ number_format((float) $r->grand_total, 2) }}</h1>
  <p>Your stay is held until <strong>{{ $r->hold_expires_at->timezone('Asia/Kolkata')->format('g:i a') }}</strong>. Pay by UPI, card, net banking or wallet.</p>
  <button class="btn gold" id="pay" type="button">Pay securely</button>
  <p class="mute" id="msg" aria-live="polite"></p>
</section>
<aside class="card">
  <h2>{{ $line->roomType->name }}</h2>
  <p class="mute">Booking {{ $r->code }} · {{ $r->arrival->format('D j M') }} to {{ $r->departure->format('D j M Y') }}</p>
  <table class="sum">
    <tr><td>Room</td><td>₹{{ number_format((float) $r->room_total, 2) }}</td></tr>
    <tr><td>GST</td><td>₹{{ number_format((float) $r->tax_total, 2) }}</td></tr>
    <tr><td><strong>Total</strong></td><td><strong>₹{{ number_format((float) $r->grand_total, 2) }}</strong></td></tr>
  </table>
</aside>
</div>
@if(($order['gateway'] ?? 'razorpay') === 'cashfree')
<script src="https://sdk.cashfree.com/js/v3/cashfree.js"></script>
<script>
{
const order = @json($order);
document.getElementById('pay').addEventListener('click', () => {
  document.getElementById('msg').textContent = 'Opening secure payment…';
  Cashfree({ mode: order.mode }).checkout({ paymentSessionId: order.payment_session_id, redirectTarget: '_self' });
});
}
</script>
@else
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
{
const order = @json($order);
const msg = document.getElementById('msg');
const verifyUrl = @json(url('/api/v2/public/reservations/'.$r->code.'/razorpay-verify'));
const doneUrl = @json(route('book.done', $r->code));
document.getElementById('pay').addEventListener('click', () => {
  const rzp = new Razorpay({
    key: order.key_id, order_id: order.order_id, amount: order.amount, currency: order.currency,
    name: 'La Plage Pondicherry', description: 'Booking ' + order.reservation,
    prefill: { name: @json($r->guest->fullName()), email: @json($r->guest->email), contact: @json($r->guest->phone) },
    theme: { color: '#0b2236' },
    handler: async (res) => {
      msg.textContent = 'Confirming your payment…';
      const r = await fetch(verifyUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify(res) });
      if (r.ok) { location.href = doneUrl; } else { msg.textContent = 'We could not confirm the payment. If money left your account, WhatsApp us and we will sort it out.'; }
    },
  });
  rzp.on('payment.failed', () => { msg.textContent = 'Payment did not go through. You can try again.'; });
  rzp.open();
});
}
</script>
@endif
@endsection
