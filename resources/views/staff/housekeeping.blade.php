@extends('staff.layout')
@section('title', 'Housekeeping')
@section('content')
<h1>Housekeeping · {{ $property->name }}</h1>
<div class="card scroll"><table>
  <thead><tr><th>Room</th><th>Type</th><th>Now</th><th>Status</th><th>Update</th></tr></thead>
  <tbody>
  @forelse($rooms as $room)
  <tr>
    <td><b>{{ $room['number'] }}</b></td>
    <td>{{ $room['room_type'] }}</td>
    <td>@if($room['departing_today'])<span class="pill hold">leaving today</span>@elseif($room['occupied'])<span class="pill checked_in">occupied</span>@else<span class="mute">vacant</span>@endif</td>
    <td><span class="pill {{ $room['housekeeping_status'] }}">{{ str_replace('_', ' ', $room['housekeeping_status']) }}</span>@if($room['notes'])<br><span class="mute">{{ $room['notes'] }}</span>@endif</td>
    <td>
      <form method="post" action="{{ route('staff.room', [$property, $room['id']]) }}" class="row">
        @csrf
        <div><label for="hs{{ $room['id'] }}" style="position:absolute;left:-9999px">Status for {{ $room['number'] }}</label>
        <select id="hs{{ $room['id'] }}" name="housekeeping_status">
          @foreach(\App\Models\Room::STATUSES as $s)<option value="{{ $s }}" @selected($s === $room['housekeeping_status'])>{{ ucfirst(str_replace('_', ' ', $s)) }}</option>@endforeach
        </select></div>
        <div><label for="hn{{ $room['id'] }}" style="position:absolute;left:-9999px">Note</label><input id="hn{{ $room['id'] }}" name="notes" placeholder="Note" value="{{ $room['notes'] }}" maxlength="200"></div>
        <div style="flex:0 0 auto"><button class="btn sm">Save</button></div>
      </form>
    </td>
  </tr>
  @empty
  <tr><td colspan="5" class="empty">No rooms set up yet.</td></tr>
  @endforelse
  </tbody>
</table></div>
@endsection
