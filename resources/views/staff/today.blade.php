@extends('staff.layout')
@section('title', 'Today')
@section('content')
<div class="row" style="justify-content:space-between;align-items:center;margin-bottom:12px">
  <h1 style="margin:0">{{ $property->name }} · {{ \Carbon\CarbonImmutable::parse($board['date'])->format('l, d M Y') }}</h1>
  @if(auth()->user()->canAt('reservations', $property->id))<a class="btn gold" href="{{ route('staff.new', $property) }}">+ New booking</a>@endif
</div>
<div class="stats">
  <div class="stat"><span class="mute">Arrivals</span><b>{{ $board['arrivals']->count() }}</b></div>
  <div class="stat"><span class="mute">Departures</span><b>{{ $board['departures']->count() }}</b></div>
  <div class="stat"><span class="mute">In house</span><b>{{ $board['in_house']->count() }}</b></div>
  @foreach($free as $name => $n)
  <div class="stat"><span class="mute">{{ $name }} free tonight</span><b>{{ $n }}</b></div>
  @endforeach
</div>
<div class="card"><h2>Arriving today</h2>@include('staff._restable', ['rows' => $board['arrivals'], 'empty' => 'No arrivals today.'])</div>
<div class="card"><h2>Leaving today</h2>@include('staff._restable', ['rows' => $board['departures'], 'empty' => 'No departures today.'])</div>
<div class="card"><h2>In house</h2>@include('staff._restable', ['rows' => $board['in_house'], 'empty' => 'Nobody checked in right now.'])</div>
@endsection
