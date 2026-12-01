@extends('staff.layout')
@section('title', $r->code)
@section('content')
@php($u = auth()->user())
<div class="row" style="justify-content:space-between;align-items:center;margin-bottom:12px">
  <h1 style="margin:0">{{ $r->code }} · {{ $r->guest->fullName() }} <span class="pill {{ $r->status }}">{{ str_replace('_', ' ', $r->status) }}</span></h1>
  <a class="btn ghost sm" href="{{ route('staff.reservations', $property) }}">← All reservations</a>
</div>
<div class="cols">
  <div class="card">
    <h2>Stay</h2>
    <table>
      <tr><th>Dates</th><td>{{ $r->arrival->format('D d M Y') }} → {{ $r->departure->format('D d M Y') }} ({{ $r->nights() }} nights)</td></tr>
      <tr><th>Room</th><td>@foreach($r->rooms as $rr){{ $rr->roomType->name }} · {{ $rr->ratePlan?->name }}@if($rr->room) · room {{ $rr->room->number }}@endif<br>@endforeach</td></tr>
      <tr><th>Guests</th><td>{{ $r->adults }} adults @if($r->children), {{ $r->children }} children @endif</td></tr>
      <tr><th>Source</th><td>{{ ucfirst(str_replace('_', ' ', $r->source)) }} @if($r->external_id)<span class="mute">#{{ $r->external_id }}</span>@endif</td></tr>
      <tr><th>Phone</th><td><a href="tel:{{ $r->guest->phone }}">{{ $r->guest->phone }}</a> @if($r->guest->phone)· <a href="https://wa.me/{{ preg_replace('/\D/', '', $r->guest->phone) }}">WhatsApp</a>@endif</td></tr>
      <tr><th>Email</th><td>{{ $r->guest->email }}</td></tr>
      @if($r->guest->company_name)<tr><th>Company</th><td>{{ $r->guest->company_name }} {{ $r->guest->gstin }}</td></tr>@endif
      @if($r->special_requests)<tr><th>Notes</th><td>{{ $r->special_requests }}</td></tr>@endif
    </table>
  </div>
  <div class="card">
    <h2>Front desk</h2>
    @if($r->status === 'confirmed' && $u->canAt('front_desk', $property->id))
    <form method="post" action="{{ route('staff.act', [$property, $r, 'check-in']) }}">
      @csrf
      <div class="form-grid">
        <div><label for="room">Room</label><select id="room" name="room_id" required>
          @foreach($rooms->where('room_type_id', $r->rooms->first()?->room_type_id) as $room)
          <option value="{{ $room->id }}">{{ $room->number }} ({{ str_replace('_', ' ', $room->housekeeping_status) }})</option>
          @endforeach
        </select></div>
        <div><label for="idt">ID type</label><select id="idt" name="id_type"><option value="aadhaar">Aadhaar</option><option value="passport">Passport</option><option value="driving_licence">Driving licence</option><option value="voter_id">Voter ID</option></select></div>
        <div><label for="idn">ID number</label><input id="idn" name="id_number" autocomplete="off"></div>
        <div><label for="nat">Nationality</label><input id="nat" name="nationality" maxlength="2" value="{{ $r->guest->nationality }}"></div>
      </div>
      @if($r->guest->isForeign())
      <p class="mute">Foreign guest: passport and visa are needed for Form C.</p>
      <div class="form-grid">
        <div><label for="pp">Passport number</label><input id="pp" name="passport_details[passport_number]" required></div>
        <div><label for="visa">Visa number</label><input id="visa" name="passport_details[visa_number]"></div>
        <div><label for="arr">Arrived in India</label><input id="arr" type="date" name="passport_details[arrived_in_india]"></div>
      </div>
      @endif
      <p><button class="btn gold">Check in</button></p>
    </form>
    @elseif($r->status === 'checked_in' && $u->canAt('front_desk', $property->id))
    <form method="post" action="{{ route('staff.act', [$property, $r, 'check-out']) }}">
      @csrf
      @if($r->balance() > 0 && $u->canAt('refunds', $property->id))
      <label style="display:flex;gap:8px;align-items:center;color:var(--ink)"><input type="checkbox" name="allow_balance" value="1" style="width:auto"> Allow check-out with ₹{{ number_format($r->balance(), 2) }} unpaid</label>
      @endif
      <p><button class="btn gold">Check out</button> @if($r->balance() > 0)<span class="mute">Take the balance of ₹{{ number_format($r->balance(), 2) }} first.</span>@endif</p>
    </form>
    @else
    <p class="mute">No front-desk action for a {{ str_replace('_', ' ', $r->status) }} booking.</p>
    @endif
    @if(in_array($r->status, ['hold', 'confirmed']) && $u->canAt('reservations', $property->id))
    <details><summary>Cancel or mark no-show</summary>
      <form method="post" action="{{ route('staff.act', [$property, $r, 'cancel']) }}" onsubmit="return confirm('Cancel {{ $r->code }}? The room goes back on sale.')">
        @csrf
        <p><label for="reason">Reason</label><input id="reason" name="reason" maxlength="200"></p>
        <label style="display:flex;gap:8px;align-items:center;color:var(--ink)"><input type="checkbox" name="no_show" value="1" style="width:auto"> Guest didn't arrive (no-show)</label>
        <p><button class="btn red sm">Cancel booking</button></p>
      </form>
    </details>
    @endif
  </div>
</div>

<div class="card">
  <h2>Bill</h2>
  <div class="scroll"><table>
    <thead><tr><th>Date</th><th>Item</th><th class="n">Qty</th><th class="n">Amount</th><th class="n">GST</th><th class="n">Total</th></tr></thead>
    <tbody>
    @foreach($r->charges as $c)
    <tr><td>{{ \Carbon\CarbonImmutable::parse($c->service_date)->format('d M') }}</td><td>{{ $c->description }} @if($c->invoice_id)<span class="pill">invoiced</span>@endif</td><td class="n">{{ rtrim(rtrim($c->quantity, '0'), '.') }}</td><td class="n">₹{{ number_format($c->amount, 2) }}</td><td class="n">{{ rtrim(rtrim($c->gst_rate, '0'), '.') }}% · ₹{{ number_format($c->tax_amount, 2) }}</td><td class="n">₹{{ number_format($c->amount + $c->tax_amount, 2) }}</td></tr>
    @endforeach
    <tr><th colspan="5" class="n">Total</th><th class="n">₹{{ number_format($r->grand_total, 2) }}</th></tr>
    <tr><td colspan="5" class="n">Paid</td><td class="n">₹{{ number_format($r->paid_total, 2) }}</td></tr>
    <tr><th colspan="5" class="n">Balance</th><th class="n">₹{{ number_format($r->balance(), 2) }}</th></tr>
    </tbody>
  </table></div>
  @if(in_array($r->status, ['confirmed', 'checked_in']) && $u->canAt('front_desk', $property->id))
  <details><summary>Add a charge (food, laundry, extra bed…)</summary>
    <form method="post" action="{{ route('staff.act', [$property, $r, 'charge']) }}" class="form-grid">
      @csrf
      <div><label for="ct">Type</label><select id="ct" name="type"><option value="food">Food</option><option value="extra_bed">Extra bed</option><option value="laundry">Laundry</option><option value="transport">Transport</option><option value="other">Other</option></select></div>
      <div><label for="cd">Description</label><input id="cd" name="description" required maxlength="120"></div>
      <div><label for="cq">Quantity</label><input id="cq" name="quantity" type="number" step="0.01" min="0.01" value="1" required></div>
      <div><label for="cu">Price each (before GST)</label><input id="cu" name="unit_price" type="number" step="0.01" min="0" required></div>
      <div><label for="cg">GST %</label><select id="cg" name="gst_rate"><option>5</option><option>18</option><option>12</option><option>0</option></select></div>
      <div><button class="btn sm">Add charge</button></div>
    </form>
  </details>
  @endif
</div>

<div class="cols">
  <div class="card">
    <h2>Payments</h2>
    @forelse($r->payments as $p)
    <div class="row" style="justify-content:space-between;border-bottom:1px solid var(--line);padding:6px 0">
      <span>{{ $p->created_at->timezone('Asia/Kolkata')->format('d M, H:i') }} · {{ strtoupper($p->method) }} @if($p->reference)<span class="mute">{{ $p->reference }}</span>@endif <span class="pill">{{ str_replace('_', ' ', $p->status) }}</span></span>
      <span>₹{{ number_format($p->amount, 2) }}@if($p->refunded_amount > 0) <span class="mute">(refunded ₹{{ number_format($p->refunded_amount, 2) }})</span>@endif</span>
    </div>
    @if(in_array($p->method, ['razorpay', 'cashfree']) && in_array($p->status, ['captured', 'partially_refunded']) && $u->canAt('refunds', $property->id))
    <details><summary class="mute">Refund this {{ ucfirst($p->method) }} payment</summary>
      <form method="post" action="{{ route('staff.refund', [$property, $p]) }}" class="row" onsubmit="return confirm('Send this refund to the guest's original payment method?')">
        @csrf<div><label for="ra{{ $p->id }}">Amount</label><input id="ra{{ $p->id }}" name="amount" type="number" step="0.01" min="1" max="{{ $p->amount - $p->refunded_amount }}" required></div><div><button class="btn red sm">Refund</button></div>
      </form>
    </details>
    @endif
    @empty
    <p class="empty">No payments yet.</p>
    @endforelse
    @if(! in_array($r->status, ['cancelled', 'no_show']) && $u->canAt('payments', $property->id))
    <form method="post" action="{{ route('staff.act', [$property, $r, 'payment']) }}" class="form-grid" style="margin-top:10px">
      @csrf
      <div><label for="pm">Method</label><select id="pm" name="method"><option value="upi">UPI</option><option value="cash">Cash</option><option value="card">Card</option><option value="bank_transfer">Bank transfer</option><option value="ota">Paid to OTA</option></select></div>
      <div><label for="pa">Amount</label><input id="pa" name="amount" type="number" step="0.01" min="1" value="{{ $r->balance() > 0 ? $r->balance() : '' }}" required></div>
      <div><label for="pr">Reference</label><input id="pr" name="reference" maxlength="80"></div>
      <div><button class="btn sm">Record payment</button></div>
    </form>
    @endif
  </div>
  <div class="card">
    <h2>GST invoices</h2>
    @forelse($r->invoices as $inv)
    <div class="row" style="justify-content:space-between;border-bottom:1px solid var(--line);padding:6px 0">
      <span><a href="{{ route('staff.invoice', [$property, $inv]) }}">{{ $inv->number }}</a> · {{ $inv->doc_type === 'credit' ? 'Credit note' : 'Invoice' }} · {{ \Carbon\CarbonImmutable::parse($inv->issue_date)->format('d M Y') }}</span>
      <span>₹{{ number_format($inv->grand_total, 2) }}</span>
    </div>
    @empty
    <p class="empty">No invoice yet.</p>
    @endforelse
    @if(! in_array($r->status, ['hold', 'cancelled']) && $u->canAt('invoices', $property->id))
    <form method="post" action="{{ route('staff.act', [$property, $r, 'invoice']) }}" style="margin-top:10px">@csrf<button class="btn sm">Issue GST invoice for uninvoiced charges</button></form>
    @endif
  </div>
</div>
@endsection
