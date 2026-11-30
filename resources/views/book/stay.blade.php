@extends('layout')
@section('title', $type->name)
@section('canonical', route('stay', $type->slug))
@section('description', \Illuminate\Support\Str::limit(strip_tags((string) $type->description), 155) ?: $type->name.' at La Plage Pondicherry. Book direct for the best rate.')
@push('head')
@if($type->photos)<meta property="og:image" content="{{ $type->photos[0] }}">@endif
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'LodgingBusiness', 'name' => $type->name, 'image' => array_slice($type->photos ?? [], 0, 5), 'containedInPlace' => ['@type' => 'LodgingBusiness', 'name' => $type->property->name], 'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'Puducherry', 'addressCountry' => 'IN'], 'priceRange' => '₹'.number_format((float) $type->base_price).' per night', 'url' => route('stay', $type->slug)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush
@section('content')
<h1>{{ $type->name }}</h1>
<p class="mute" style="margin:0">{{ collect([$type->bed_info, 'sleeps up to '.$type->max_occupancy, $type->size_label])->filter()->join(' · ') }}</p>
@if($type->photos)
<div class="gallery">
  @foreach(array_slice($type->photos, 0, 5) as $i => $p)<img src="{{ $p }}" alt="{{ $type->name }} photo {{ $i + 1 }}" @if($i) loading="lazy" @endif>@endforeach
</div>
@endif
<div class="stay">
  <div>
    @if($type->subtitle)<h2>{{ $type->subtitle }}</h2>@endif
    @if ($type->description)<p class="desc">{{ $type->description }}</p>@endif
    @if($type->amenities)
    <h2 style="margin-top:24px">What this place offers</h2>
    <ul class="amen">@foreach($type->amenities as $a)<li>✓ {{ $a }}</li>@endforeach</ul>
    @endif
  </div>
  <aside class="card">
    <div><span class="price">₹{{ number_format((float) $type->base_price) }}</span> <span class="mute">night, from</span></div>
    @include('book._searchbar', ['action' => route('stay', $type->slug)])
    @if (! $free)
      <h2>Booked for these dates</h2><p>Try other dates, or <a href="{{ route('book', $s) }}">see the other stays</a>.</p>
    @elseif (! $offers)
      <h2>Not available with these settings</h2><p class="mute">This may be a minimum-stay rule or too many guests. Try more nights or fewer guests.</p>
    @else
      @foreach ($offers as $o) @include('book._offer') @endforeach
    @endif
    <p class="mute" style="margin:8px 0 0">Pay securely with UPI, card or net banking. GST invoice included.</p>
  </aside>
</div>
@endsection
