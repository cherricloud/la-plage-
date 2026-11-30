@extends('layout')
@section('title', 'Booking '.$r->code)
@section('noindex', true)
@php($line = $r->rooms->first())
@section('content')
<section class="card">
@if (in_array($r->status, ['confirmed', 'checked_in', 'checked_out']))
  <h1>You're booked. See you in Pondicherry!</h1>
  <p>Booking <strong>{{ $r->code }}</strong> is confirmed. We've sent the details to {{ $r->guest->email }}.</p>
@elseif ($r->status === 'hold')
  <h1>Waiting for your payment</h1>
  <p>Booking {{ $r->code }} is held until {{ $r->hold_expires_at->timezone('Asia/Kolkata')->format('g:i a') }}. <a href="{{ route('book.pay', $r->code) }}">Go to payment</a>.</p>
@else
  <h1>This booking was not completed</h1>
  <p>The hold expired before payment. <a href="{{ route('book') }}">Search again</a>.</p>
@endif
  <table class="sum">
    <tr><td>Stay</td><td>{{ $line->roomType->name }}</td></tr>
    <tr><td>Dates</td><td>{{ $r->arrival->format('D j M') }} to {{ $r->departure->format('D j M Y') }}</td></tr>
    <tr><td>Guests</td><td>{{ $r->adults }} adults{{ $r->children ? ', '.$r->children.' children' : '' }}</td></tr>
    <tr><td>Paid</td><td>₹{{ number_format((float) $r->paid_total, 2) }} of ₹{{ number_format((float) $r->grand_total, 2) }}</td></tr>
  </table>
</section>
@endsection
