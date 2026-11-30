@php($current = $c->externalId($kind, $id))
<label for="m{{ $kind }}{{ $id }}" style="position:absolute;left:-9999px">Channex id</label>
@if($options)
<select id="m{{ $kind }}{{ $id }}" name="{{ $kind }}[{{ $id }}]"><option value="">Not sent</option>
  @foreach($options as $eid => $title)<option value="{{ $eid }}" @selected($current === $eid)>{{ $title }}</option>@endforeach
  @if($current && ! isset($options[$current]))<option value="{{ $current }}" selected>{{ $current }} (not found in Channex)</option>@endif
</select>
@else
<input id="m{{ $kind }}{{ $id }}" name="{{ $kind }}[{{ $id }}]" value="{{ $current }}" placeholder="Channex id">
@endif
