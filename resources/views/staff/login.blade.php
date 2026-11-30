@extends('staff.layout')
@section('title', 'Sign in')
@section('content')
<div class="card" style="max-width:420px;margin:8vh auto">
  <h1>La Plage staff sign in</h1>
  <form method="post" action="{{ url('/staff/login') }}">
    @csrf
    <p><label for="email">Email</label><input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username"></p>
    <p><label for="password">Password</label><input id="password" name="password" type="password" required autocomplete="current-password"></p>
    <p><label style="display:flex;gap:8px;align-items:center;color:var(--ink)"><input type="checkbox" name="remember" value="1" style="width:auto"> Keep me signed in on this device</label></p>
    <button class="btn" style="width:100%">Sign in</button>
  </form>
</div>
@endsection
