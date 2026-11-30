@extends('staff.layout')
@section('title', $inv->number)
@section('content')
@php($p = $inv->property)
<div class="noprint row" style="margin-bottom:12px">
  <a class="btn ghost sm" href="{{ route('staff.reservation', [$p, $inv->reservation]) }}">← Back to booking</a>
  <button class="btn sm" onclick="print()">Print / save as PDF</button>
  @if($inv->doc_type === 'invoice' && auth()->user()->canAt('refunds', $p->id))
  <form method="post" action="{{ route('staff.credit', [$p, $inv]) }}" onsubmit="return confirm('Issue a credit note cancelling {{ $inv->number }}?')">@csrf<button class="btn red sm">Issue credit note</button></form>
  @endif
</div>
<div class="card">
  <div class="row" style="justify-content:space-between">
    <div>
      <h1 style="margin:0">{{ $p->legal_name ?: $p->name }}</h1>
      <div class="mute">{{ $p->address_line }} {{ $p->city }} {{ $p->pincode }}, {{ $p->state }} (state code {{ $p->state_code }})</div>
      <div>GSTIN: <b>{{ $inv->supplier_gstin ?: 'not set' }}</b></div>
    </div>
    <div style="text-align:right">
      <h2 style="margin:0">{{ $inv->doc_type === 'credit' ? 'Credit note' : 'Tax invoice' }}</h2>
      <div>No. <b>{{ $inv->number }}</b></div>
      <div>Date {{ \Carbon\CarbonImmutable::parse($inv->issue_date)->format('d M Y') }}</div>
      <div class="mute">Booking {{ $inv->reservation->code }}</div>
    </div>
  </div>
  <hr style="border:0;border-top:1px solid var(--line);margin:14px 0">
  <div>Bill to: <b>{{ $inv->buyer_name }}</b> @if($inv->buyer_gstin)· GSTIN {{ $inv->buyer_gstin }}@endif</div>
  <div class="mute">Place of supply: state code {{ $inv->place_of_supply }}</div>
  <div class="scroll" style="margin-top:12px"><table>
    <thead><tr><th>Description</th><th>SAC</th><th class="n">Qty</th><th class="n">Rate</th><th class="n">Taxable</th><th class="n">GST %</th><th class="n">CGST</th><th class="n">SGST</th><th class="n">IGST</th><th class="n">Total</th></tr></thead>
    <tbody>
    @foreach($inv->lines as $l)
    <tr><td>{{ $l->description }}</td><td>{{ $l->sac_code }}</td><td class="n">{{ rtrim(rtrim($l->quantity, '0'), '.') }}</td><td class="n">{{ number_format($l->unit_price, 2) }}</td><td class="n">{{ number_format($l->taxable_value, 2) }}</td><td class="n">{{ rtrim(rtrim($l->gst_rate, '0'), '.') }}</td><td class="n">{{ number_format($l->cgst, 2) }}</td><td class="n">{{ number_format($l->sgst, 2) }}</td><td class="n">{{ number_format($l->igst, 2) }}</td><td class="n">{{ number_format($l->total, 2) }}</td></tr>
    @endforeach
    <tr><th colspan="4">Total</th><th class="n">{{ number_format($inv->taxable_total, 2) }}</th><th></th><th class="n">{{ number_format($inv->cgst_total, 2) }}</th><th class="n">{{ number_format($inv->sgst_total, 2) }}</th><th class="n">{{ number_format($inv->igst_total, 2) }}</th><th class="n">₹{{ number_format($inv->grand_total, 2) }}</th></tr>
    </tbody>
  </table></div>
  <p class="mute">This is a computer-generated document.</p>
</div>
@endsection
