<form class="searchbar" method="get" action="{{ $action ?? route('book') }}">
  <div><label for="arrival">Check in</label><input id="arrival" type="date" name="arrival" value="{{ $s['arrival'] }}" min="{{ now('Asia/Kolkata')->toDateString() }}" required></div>
  <div><label for="departure">Check out</label><input id="departure" type="date" name="departure" value="{{ $s['departure'] }}" required></div>
  <div><label for="adults">Adults</label><input id="adults" type="number" name="adults" min="1" max="20" value="{{ $s['adults'] }}"></div>
  <div><label for="children">Children</label><input id="children" type="number" name="children" min="0" max="20" value="{{ $s['children'] }}"></div>
  <button class="btn gold" type="submit">Check availability</button>
</form>
