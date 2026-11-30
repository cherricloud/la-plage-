@extends('staff.layout')
@section('title', 'Reservations')
@section('content')
<div class="row" style="justify-content:space-between;align-items:center;margin-bottom:12px">
  <h1 style="margin:0">Reservations</h1>
  @if(auth()->user()->canAt('reservations', $property->id))<a class="btn gold" href="{{ route('staff.new', $property) }}">+ New booking</a>@endif
</div>
<form class="card form-grid" method="get">
  <div><label for="search">Name, phone or booking code</label><input id="search" name="search" value="{{ request('search') }}"></div>
  <div><label for="from">Staying from</label><input id="from" type="date" name="from" value="{{ request('from') }}"></div>
  <div><label for="to">Staying until</label><input id="to" type="date" name="to" value="{{ request('to') }}"></div>
  <div><label for="status">Status</label><select id="status" name="status">
    <option value="">Any</option>
    @foreach(['confirmed' => 'Confirmed', 'checked_in' => 'Checked in', 'checked_out' => 'Checked out', 'hold' => 'Unpaid hold', 'cancelled,no_show' => 'Cancelled / no-show'] as $v => $l)
    <option value="{{ $v }}" @selected(request('status') === $v)>{{ $l }}</option>
    @endforeach
  </select></div>
  <div><button class="btn">Search</button></div>
</form>
<div class="card">@include('staff._restable', ['rows' => collect($list->items()), 'empty' => 'No bookings match.'])
@if($list->hasMorePages())<p><a href="{{ $list->appends(request()->query())->nextPageUrl() }}">Next page →</a></p>@endif
</div>
@endsection
