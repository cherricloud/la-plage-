@extends('staff.layout')
@section('title', 'Settings')
@section('content')
@php($secret = fn ($k) => $saved($k) ? 'Saved (leave empty to keep)' : 'Not set')
<div class="row" style="justify-content:space-between;align-items:center;margin-bottom:12px">
  <h1 style="margin:0">Settings</h1>
  @if($property)<a class="btn ghost sm" href="{{ route('staff.today', $property) }}">← Back</a>@endif
</div>
<p class="mute" style="margin-top:-6px">Only you (the owner) see this page. Keys are stored encrypted and never shown again after saving.</p>

<form method="post" action="{{ route('staff.settings.update') }}">
@csrf
<div class="card">
  <h2>Online payments: Cashfree</h2>
  <p class="mute">Cashfree Dashboard → Payment Gateway → Developers → API Keys. Start with <b>Test</b> keys; switch to Live after a test booking works.</p>
  <div class="form-grid">
    <div><label for="gw">Website uses</label><select id="gw" name="services_payments_gateway">
      <option value="cashfree" @selected(config('services.payments.gateway') !== 'razorpay')>Cashfree</option>
      <option value="razorpay" @selected(config('services.payments.gateway') === 'razorpay')>Razorpay</option></select></div>
    <div><label for="cfenv">Mode</label><select id="cfenv" name="services_cashfree_env">
      <option value="sandbox" @selected(config('services.cashfree.env') !== 'production')>Test (sandbox)</option>
      <option value="production" @selected(config('services.cashfree.env') === 'production')>Live (real money)</option></select></div>
    <div><label for="cfid">App ID</label><input id="cfid" name="services_cashfree_app_id" autocomplete="off" placeholder="{{ config('services.cashfree.app_id') ? 'Saved: '.\Illuminate\Support\Str::mask((string) config('services.cashfree.app_id'), '•', 4) : 'Not set' }}"></div>
    <div><label for="cfsk">Secret Key</label><input id="cfsk" name="services_cashfree_secret_key" type="password" autocomplete="new-password" placeholder="{{ $secret('services.cashfree.secret_key') }}"></div>
  </div>
  <p class="mute" style="margin-top:10px">In Cashfree → Developers → Webhooks, add this URL for payment events:<br><code>{{ url('/api/v2/webhooks/cashfree') }}</code></p>
</div>

<div class="card">
  <h2>WhatsApp: Wati</h2>
  <p class="mute">Wati → API Docs shows the API endpoint and access token. Messages go out only after their templates are approved in Wati.</p>
  <div class="form-grid">
    <div><label for="wurl">API endpoint</label><input id="wurl" name="services_wati_url" placeholder="{{ config('services.wati.url') ?: 'https://live-mt-server.wati.io/12345' }}"></div>
    <div><label for="wtok">Access token</label><input id="wtok" name="services_wati_token" type="password" autocomplete="new-password" placeholder="{{ $secret('services.wati.token') }}"></div>
    <div><label for="wown">Your WhatsApp number (booking alerts)</label><input id="wown" name="services_wati_owner_phone" placeholder="{{ config('services.wati.owner_phone') ?: '+91…' }}"></div>
  </div>
</div>

<div class="card">
  <h2>SMS</h2>
  <p class="mute">Indian SMS needs DLT registration: a 6-letter sender ID and approved templates from your provider.</p>
  <div class="form-grid">
    <div><label for="smsp">Provider</label><select id="smsp" name="services_sms_provider"><option value="">Not used</option>
      @foreach(['msg91' => 'MSG91', 'fast2sms' => 'Fast2SMS', 'textlocal' => 'Textlocal'] as $v => $l)<option value="{{ $v }}" @selected(config('services.sms.provider') === $v)>{{ $l }}</option>@endforeach</select></div>
    <div><label for="smsk">API key</label><input id="smsk" name="services_sms_api_key" type="password" autocomplete="new-password" placeholder="{{ $secret('services.sms.api_key') }}"></div>
    <div><label for="smss">Sender ID</label><input id="smss" name="services_sms_sender" maxlength="11" placeholder="{{ config('services.sms.sender') ?: 'LAPLGE' }}"></div>
    <div><label for="smsd">DLT entity ID</label><input id="smsd" name="services_sms_dlt_entity_id" placeholder="{{ config('services.sms.dlt_entity_id') ?: '' }}"></div>
  </div>
</div>
<button class="btn gold">Save settings</button>
</form>

<form method="post" action="{{ route('staff.settings.cashfree') }}" style="margin-top:12px">@csrf<button class="btn ghost sm">Test the Cashfree keys (no money moves)</button></form>
@endsection
