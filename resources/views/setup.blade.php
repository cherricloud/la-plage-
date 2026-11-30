@extends('layout')
@section('title', 'First-time setup')
@section('noindex', true)
@section('content')
<section class="card" style="max-width:520px">
@isset($done)
  <h1>Owner account created</h1>
  <p>This setup page is now switched off. Sign in to the staff app with this email and password.</p>
  <p><a class="btn" href="{{ route('login') }}">Go to staff login</a></p>
@else
  <h1>Create the owner login</h1>
  <p class="mute">Only shown once, before anyone has an account. The owner can see and manage every property.</p>
  <form method="post" action="{{ url('/setup') }}">
    @csrf
    <label for="name">Your name</label><input id="name" name="name" value="{{ old('name') }}" required>
    <label for="email" style="margin-top:10px">Email</label><input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username">
    <label for="password" style="margin-top:10px">Password (at least 10 characters)</label><input id="password" type="password" name="password" required autocomplete="new-password">
    <label for="password_confirmation" style="margin-top:10px">Password again</label><input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">
    <p><button class="btn gold" type="submit">Create owner login</button></p>
  </form>
@endisset
</section>
@endsection
