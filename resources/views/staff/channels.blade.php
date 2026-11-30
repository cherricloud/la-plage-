@extends('staff.layout')
@section('title', 'Channels')
@section('content')
<h1>Channel manager · {{ $property->name }}</h1>
<p class="mute" style="margin-top:-8px">Your prices, free rooms and rules go out to Airbnb, Booking.com, Agoda, MakeMyTrip and Goibibo through Channex, and their bookings come back here and block the room everywhere else.</p>

<div class="stats">
  <div class="stat"><span class="mute">Status</span><b style="font-size:18px">{{ $c ? $statuses[$c->status] : 'Not connected' }}</b></div>
  <div class="stat"><span class="mute">Waiting to send</span><b>{{ $pending }}</b></div>
  <div class="stat"><span class="mute">Failed after retries</span><b @if($failed) style="color:var(--bad)" @endif>{{ $failed }}</b></div>
  <div class="stat"><span class="mute">Last full sync</span><b style="font-size:16px">{{ $c?->last_full_sync_at?->timezone('Asia/Kolkata')->format('d M, H:i') ?? '–' }}</b></div>
</div>

<div class="card">
  <h2>1. Connect to Channex</h2>
  <form method="post" action="{{ route('staff.channels.connect', $property) }}" class="form-grid">
    @csrf
    <div><label for="key">Channex API key</label>
      <input id="key" name="api_key" type="password" autocomplete="off" placeholder="{{ ! empty($c?->credentials['api_key']) ? 'Saved (leave empty to keep)' : ($otherKey ? 'Leave empty to use the key from your other property' : 'Paste from Channex → Profile → API keys') }}"></div>
    <div><label for="ep">Channex property</label>
      @if($catalog && $catalog['properties'])
      <select id="ep" name="external_property_id"><option value="">Choose…</option>
        @foreach($catalog['properties'] as $id => $title)<option value="{{ $id }}" @selected($c?->external_property_id === $id)>{{ $title }}</option>@endforeach
      </select>
      @else
      <input id="ep" name="external_property_id" value="{{ $c?->external_property_id }}" placeholder="Save the key first, then pick from a list">
      @endif
    </div>
    <div><label for="st">Sending</label><select id="st" name="status">
      @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected(($c?->status ?? 'draft') === $v)>{{ $l }}</option>@endforeach
    </select></div>
    <div><button class="btn gold">Save</button></div>
  </form>
  @if($catalogError)<p class="flash bad" style="margin-top:12px">Channex didn't accept the connection: {{ \Illuminate\Support\Str::limit($catalogError, 200) }}</p>@endif
  @if($catalog)<p class="mute" style="margin-top:10px">✓ Connected to Channex ({{ count($catalog['properties']) }} propert{{ count($catalog['properties']) === 1 ? 'y' : 'ies' }} in the account).</p>@endif
</div>

@if($c)
<form method="post" action="{{ route('staff.channels.mappings', $property) }}" class="card">
  @csrf
  <h2>2. Match your rooms to Channex rooms</h2>
  <p class="mute">Only matched rooms and rates are sent. A booking for an unmatched room shows as an error below.</p>
  <div class="scroll"><table>
    <thead><tr><th>Here</th><th>In Channex</th></tr></thead>
    <tbody>
    @foreach($types as $t)
      <tr><td><b>{{ $t->name }}</b> <span class="mute">room type</span></td><td>@include('staff._chmap', ['kind' => 'room_type', 'id' => $t->id, 'options' => $catalog['room_types'] ?? []])</td></tr>
      @foreach($t->ratePlans as $p)
      <tr><td style="padding-left:24px">{{ $p->name }} <span class="mute">rate plan</span></td><td>@include('staff._chmap', ['kind' => 'rate_plan', 'id' => $p->id, 'options' => $catalog['rate_plans'] ?? []])</td></tr>
      @endforeach
    @endforeach
    </tbody>
  </table></div>
  <p><button class="btn">Save matching</button></p>
</form>

<div class="card">
  <div class="row" style="justify-content:space-between;align-items:center">
    <h2 style="margin:0">3. Sync log</h2>
    @if(in_array($c->status, ['testing', 'live']))
    <form method="post" action="{{ route('staff.channels.sync', $property) }}">@csrf<button class="btn sm ghost">Send everything again (365 days)</button></form>
    @endif
  </div>
  <p class="mute">Changes go out every minute and bookings come in every 5 minutes. Anything that fails is retried automatically.</p>
  @if($logs->isEmpty())
  <p class="empty">Nothing sent or received yet.</p>
  @else
  <div class="scroll"><table>
    <thead><tr><th>When</th><th>Direction</th><th>What</th><th>Result</th></tr></thead>
    <tbody>
    @foreach($logs as $l)
    <tr><td style="white-space:nowrap">{{ \Carbon\Carbon::parse($l->created_at)->timezone('Asia/Kolkata')->format('d M H:i') }}</td><td>{{ $l->direction === 'push' ? 'Sent to OTAs' : 'Booking from OTA' }}</td><td>{{ str_replace('_', ' ', $l->kind) }}</td>
      <td>@if($l->ok)<span class="pill clean">ok</span>@else<span class="pill out_of_order">failed</span>@endif <span class="mute">{{ \Illuminate\Support\Str::limit($l->summary, 160) }}</span></td></tr>
    @endforeach
    </tbody>
  </table></div>
  @endif
</div>
@endif
@endsection
