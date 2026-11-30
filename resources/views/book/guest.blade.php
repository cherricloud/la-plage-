@extends('layout')
@section('title', 'Your details')
@section('noindex', true)
@section('content')
<div class="stay">
<section class="card">
  <h1>Your details</h1>
  <form method="post" action="{{ route('book.hold', [$type->slug, $plan->id]) }}">
    @csrf
    @foreach (['arrival', 'departure', 'adults', 'children'] as $k)<input type="hidden" name="{{ $k }}" value="{{ $s[$k] }}">@endforeach
    <div class="grid2">
      <div><label for="first_name">First name</label><input id="first_name" name="first_name" value="{{ old('first_name') }}" required autocomplete="given-name"></div>
      <div><label for="last_name">Last name</label><input id="last_name" name="last_name" value="{{ old('last_name') }}" autocomplete="family-name"></div>
      <div><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email"></div>
      <div><label for="phone">Mobile (WhatsApp)</label><input id="phone" type="tel" name="phone" value="{{ old('phone') }}" required autocomplete="tel" placeholder="+91 98xxx xxxxx"></div>
    </div>
    <details style="margin:14px 0"><summary>Need a GST invoice for your company?</summary>
      <div class="grid2" style="margin-top:10px">
        <div><label for="company_name">Company name</label><input id="company_name" name="company_name" value="{{ old('company_name') }}"></div>
        <div><label for="gstin">Company GSTIN</label><input id="gstin" name="gstin" value="{{ old('gstin') }}" maxlength="15"></div>
      </div></details>
    <label for="special_requests">Anything we should know?</label>
    <textarea id="special_requests" name="special_requests" rows="3">{{ old('special_requests') }}</textarea>
    <p class="mute">We hold the stay for 15 minutes while you pay.</p>
    <button class="btn gold" type="submit">Continue to payment</button>
  </form>
</section>
<aside class="card">
  <h2>{{ $type->name }}</h2>
  <p class="mute">{{ $plan->name }} · {{ $s['adults'] }} adults{{ $s['children'] ? ', '.$s['children'].' children' : '' }}</p>
  <table class="sum">
    @foreach ($quote['nightly'] as $d => $p)<tr><td>{{ \Carbon\Carbon::parse($d)->format('D j M') }}</td><td>₹{{ number_format($p) }}</td></tr>@endforeach
    <tr><td><strong>Room total</strong></td><td><strong>₹{{ number_format($quote['total']) }}</strong></td></tr>
  </table>
  <p class="mute">GST is added on the next step: 5% a night up to ₹7,500, 18% above.</p>
</aside>
</div>
@endsection
