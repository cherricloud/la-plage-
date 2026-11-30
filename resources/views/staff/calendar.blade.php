@extends('staff.layout')
@section('title', 'Rates & availability')
@section('content')
@php($days = collect(\Carbon\CarbonPeriod::create($from, \Carbon\CarbonImmutable::parse($from)->addDays(13)))->map->toDateString())
@php($canEdit = auth()->user()->canAt('rates', $property->id))
<div class="row" style="justify-content:space-between;align-items:center;margin-bottom:12px">
  <h1 style="margin:0">Rates &amp; availability</h1>
  <div class="row" style="flex:0 0 auto">
    <a class="btn ghost sm" href="?from={{ \Carbon\CarbonImmutable::parse($from)->subDays(14)->toDateString() }}">← 2 weeks</a>
    <form method="get" class="row"><div><label for="jump" style="position:absolute;left:-9999px">Start date</label><input id="jump" type="date" name="from" value="{{ $from }}" onchange="this.form.submit()"></div></form>
    <a class="btn ghost sm" href="?from={{ \Carbon\CarbonImmutable::parse($from)->addDays(14)->toDateString() }}">2 weeks →</a>
  </div>
</div>
<div class="card scroll">
<table style="min-width:1100px">
  <thead><tr><th></th>@foreach($days as $d)<th class="n" @if(in_array(\Carbon\CarbonImmutable::parse($d)->dayOfWeek, [5, 6])) style="background:#fbf6ea" @endif>{{ \Carbon\CarbonImmutable::parse($d)->format('D') }}<br>{{ \Carbon\CarbonImmutable::parse($d)->format('d M') }}</th>@endforeach</tr></thead>
  <tbody>
  @foreach($grid as $t)
    <tr><th colspan="{{ $days->count() + 1 }}" style="background:#f4f6f8;color:var(--ink);text-transform:none;font-size:14px">{{ $t['room_type']['name'] }}</th></tr>
    <tr><td class="mute">Rooms free</td>@foreach($days as $d)@php($a = $t['availability'][$d] ?? null)<td class="n" @if($a && $a['available'] === 0) style="color:var(--bad);font-weight:700" @endif>{{ $a['available'] ?? '–' }}@if($a && $a['blocked'])<br><span class="mute">{{ $a['blocked'] }} blocked</span>@endif</td>@endforeach</tr>
    @foreach($t['rate_plans'] as $p)
    <tr><td class="mute">{{ $p['name'] }}@if($p['derived']) <span class="pill">derived</span>@endif</td>
      @foreach($days as $d)@php($x = $p['days'][$d])
      <td class="n" @if($x['stop_sell']) style="background:var(--badbg)" @endif>₹{{ number_format($x['price']) }}@if($x['min_stay'] > 1)<br><span class="mute">min {{ $x['min_stay'] }}</span>@endif @if($x['stop_sell'])<br><span class="mute">stop sell</span>@endif @if($x['closed_to_arrival'])<br><span class="mute">no arrival</span>@endif</td>
      @endforeach
    </tr>
    @endforeach
  @endforeach
  </tbody>
</table>
</div>
@if($canEdit)
<form method="post" action="{{ route('staff.calendar.update', $property) }}" class="card">
  @csrf
  <h2>Change rates or availability for a date range</h2>
  <p class="mute">Leave a field empty to keep it as it is. Changes go to the OTAs on the next sync once a channel is connected.</p>
  <div class="form-grid">
    <div><label for="cf">From</label><input id="cf" type="date" name="from" value="{{ old('from', $from) }}" required></div>
    <div><label for="ct">To (including)</label><input id="ct" type="date" name="to" value="{{ old('to', $from) }}" required></div>
    <div><label for="rp">Rate plan (for price and rules)</label><select id="rp" name="rate_plan_id"><option value="">None</option>
      @foreach($grid as $t) @foreach($t['rate_plans'] as $p) @if(! $p['derived'])<option value="{{ $p['id'] }}">{{ $t['room_type']['name'] }} · {{ $p['name'] }}</option>@endif @endforeach @endforeach
    </select></div>
    <div><label for="pr">Price per night (₹, before GST)</label><input id="pr" type="number" name="price" min="0" step="1"></div>
    <div><label for="ms">Minimum stay</label><input id="ms" type="number" name="min_stay" min="1" max="60"></div>
    <div><label for="ss">Stop sell</label><select id="ss" name="stop_sell"><option value="">Keep</option><option value="1">Stop selling</option><option value="0">Open for sale</option></select></div>
    <div><label for="cta">Arrivals</label><select id="cta" name="closed_to_arrival"><option value="">Keep</option><option value="1">Closed to arrival</option><option value="0">Open</option></select></div>
    <div><label for="rt">Room type (to block rooms)</label><select id="rt" name="room_type_id"><option value="">None</option>@foreach($grid as $t)<option value="{{ $t['room_type']['id'] }}">{{ $t['room_type']['name'] }}</option>@endforeach</select></div>
    <div><label for="bl">Rooms blocked (owner use / repair)</label><input id="bl" type="number" name="blocked" min="0"></div>
  </div>
  <fieldset style="border:0;padding:0;margin:12px 0"><legend class="mute">Only on these days (none ticked = every day)</legend>
    @foreach(['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $i => $w)
    <label style="display:inline-flex;gap:4px;align-items:center;margin-right:12px;color:var(--ink)"><input type="checkbox" name="weekdays[]" value="{{ $i }}" style="width:auto"> {{ $w }}</label>
    @endforeach
  </fieldset>
  <button class="btn gold">Save changes</button>
</form>
@endif
@endsection
