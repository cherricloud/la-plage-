@extends('layout')
@section('title', $type->name)
@section('canonical', route('stay', $type->slug))
@section('description', \Illuminate\Support\Str::limit(strip_tags((string) $type->description), 155) ?: $type->name.' at La Plage Pondicherry. Book direct for the best rate.')
@push('head')
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'LodgingBusiness', 'name' => $type->name, 'containedInPlace' => ['@type' => 'LodgingBusiness', 'name' => $type->property->name], 'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'Puducherry', 'addressCountry' => 'IN'], 'priceRange' => '₹'.number_format((float) $type->base_price).' per night', 'url' => route('stay', $type->slug)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush
@section('content')
<h1>{{ $type->name }}</h1>
<p class="mute">{{ $type->property->name }} · sleeps up to {{ $type->max_occupancy }} · from ₹{{ number_format((float) $type->base_price) }} a night</p>
@if ($type->description)<p>{{ $type->description }}</p>@endif
@include('book._searchbar', ['action' => route('stay', $type->slug)])
<section class="card">
  @if (! $free)
    <h2>Booked for these dates</h2><p>Try other dates, or <a href="{{ route('book', $s) }}">see the other stays</a>.</p>
  @elseif (! $offers)
    <h2>Not available with these settings</h2><p class="mute">This may be a minimum-stay rule or too many guests. Try more nights or fewer guests.</p>
  @else
    @foreach ($offers as $o) @include('book._offer') @endforeach
  @endif
</section>
@endsection
