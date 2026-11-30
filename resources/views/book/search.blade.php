@extends('layout')
@section('title', 'Book direct')
@section('canonical', route('book'))
@section('content')
<h1>Book your stay direct</h1>
<p class="mute">Best rate on our own website, instant confirmation, and a GST invoice by email.</p>
@include('book._searchbar')
@if ($tooEarly)
  <p>Please pick a check-in date from today onwards.</p>
@elseif (! $results)
  <div class="card"><h2>Nothing free for these dates</h2><p>Try other dates, or message us on WhatsApp and we'll find you something.</p></div>
@else
  <p class="mute">{{ count($results) }} {{ \Illuminate\Support\Str::plural('stay', count($results)) }} free for {{ $nights }} {{ \Illuminate\Support\Str::plural('night', $nights) }}</p>
  @foreach ($results as $res)
    @php($type = $res['type'])
    <section class="card">
      <h2><a href="{{ route('stay', [$type->slug] + $s) }}">{{ $type->name }}</a></h2>
      <div class="mute">{{ $type->property->name }} · sleeps up to {{ $type->max_occupancy }}</div>
      @foreach ($res['offers'] as $o) @include('book._offer') @endforeach
    </section>
  @endforeach
@endif
@endsection
