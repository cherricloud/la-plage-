<div class="offer">
  <div><strong>{{ $o['plan']->name }}</strong>
    <div class="mute">{{ $o['plan']->is_refundable ? 'Free cancellation up to '.$o['plan']->free_cancel_days.' days before arrival' : 'Non-refundable' }}</div></div>
  <div style="text-align:right"><div class="price">₹{{ number_format($o['total']) }}</div><div class="mute">for {{ count($o['nightly']) }} {{ \Illuminate\Support\Str::plural('night', count($o['nightly'])) }}, plus GST</div></div>
  <a class="btn" href="{{ route('book.guest', [$type->slug, $o['plan']->id] + $s) }}">Book</a>
</div>
