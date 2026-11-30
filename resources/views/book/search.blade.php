@extends('layout')
@section('title', 'Book direct')
@section('canonical', route('book'))
@section('content')
<h1>Stays at La Plage</h1>
<p class="mute">Best rate on our own website, instant confirmation, and a GST invoice by email.</p>
@include('book._searchbar')
@if ($tooEarly)
  <p>Please pick a check-in date from today onwards.</p>
@elseif (! $results)
  <div class="card"><h2>Nothing free for these dates</h2><p>Try other dates, or message us on WhatsApp and we'll find you something.</p></div>
@else
  <p class="mute">{{ count($results) }} {{ \Illuminate\Support\Str::plural('stay', count($results)) }} free for {{ $nights }} {{ \Illuminate\Support\Str::plural('night', $nights) }}</p>
  <div class="grid">
  @foreach ($results as $res)
    @php($type = $res['type'])
    @php($best = collect($res['offers'])->sortBy('total')->first())
    <a class="tile" href="{{ route('stay', [$type->slug] + $s) }}">
      <div class="ph">@if($type->photos)<img src="{{ $type->photos[0] }}" alt="{{ $type->name }}" loading="lazy">@endif</div>
      <h2>{{ $type->name }}</h2>
      <div class="mute">{{ collect([$type->bed_info, $type->max_occupancy.' guests', $type->size_label])->filter()->join(' · ') }}</div>
      @if($best)<div style="margin-top:4px"><b>₹{{ number_format($best['total']) }}</b> <span class="mute">for {{ $nights }} {{ \Illuminate\Support\Str::plural('night', $nights) }} + GST</span></div>@endif
    </a>
  @endforeach
  </div>
@endif
@endsection
