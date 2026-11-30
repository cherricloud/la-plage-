@extends('staff.layout')
@section('title', 'New booking')
@section('content')
<h1>New booking · {{ $property->name }}</h1>
<form method="post" action="{{ route('staff.store', $property) }}" class="card">
  @csrf
  <h2>Stay</h2>
  <div class="form-grid">
    <div><label for="plan">Room and rate</label><select id="plan" name="rate_plan_id" required>
      @foreach($types as $t) @foreach($t->ratePlans as $p)
      <option value="{{ $p->id }}" @selected(old('rate_plan_id') == $p->id)>{{ $t->name }} · {{ $p->name }}</option>
      @endforeach @endforeach
    </select></div>
    <div><label for="arrival">Check-in</label><input id="arrival" type="date" name="arrival" value="{{ old('arrival', now('Asia/Kolkata')->toDateString()) }}" required></div>
    <div><label for="departure">Check-out</label><input id="departure" type="date" name="departure" value="{{ old('departure', now('Asia/Kolkata')->addDay()->toDateString()) }}" required></div>
    <div><label for="adults">Adults</label><input id="adults" type="number" name="adults" min="1" max="20" value="{{ old('adults', 2) }}" required></div>
    <div><label for="children">Children</label><input id="children" type="number" name="children" min="0" max="20" value="{{ old('children', 0) }}"></div>
    <div><label for="source">Booked by</label><select id="source" name="source">
      @foreach(['front_desk' => 'Walk-in', 'phone' => 'Phone', 'whatsapp' => 'WhatsApp'] as $v => $l)
      <option value="{{ $v }}" @selected(old('source') === $v)>{{ $l }}</option>
      @endforeach
    </select></div>
  </div>
  <p class="mute">The price comes from Rates &amp; availability, with GST added per night.</p>
  <h2>Guest</h2>
  <div class="form-grid">
    <div><label for="fn">First name</label><input id="fn" name="guest[first_name]" value="{{ old('guest.first_name') }}" required></div>
    <div><label for="ln">Last name</label><input id="ln" name="guest[last_name]" value="{{ old('guest.last_name') }}"></div>
    <div><label for="ph">Phone</label><input id="ph" name="guest[phone]" type="tel" value="{{ old('guest.phone') }}" required></div>
    <div><label for="em">Email</label><input id="em" name="guest[email]" type="email" value="{{ old('guest.email') }}"></div>
    <div><label for="na">Nationality (2 letters)</label><input id="na" name="guest[nationality]" maxlength="2" value="{{ old('guest.nationality', 'IN') }}"></div>
    <div><label for="co">Company (for GST invoice)</label><input id="co" name="guest[company_name]" value="{{ old('guest.company_name') }}"></div>
    <div><label for="gst">Company GSTIN</label><input id="gst" name="guest[gstin]" maxlength="15" value="{{ old('guest.gstin') }}"></div>
  </div>
  <p><label for="sr">Notes / special requests</label><textarea id="sr" name="special_requests" rows="2">{{ old('special_requests') }}</textarea></p>
  <button class="btn gold">Create booking</button>
</form>
@endsection
