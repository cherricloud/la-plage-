<tr>
  <td><a href="{{ route('staff.reservation', [$property, $r]) }}">{{ $r->code }}</a><br><span class="mute">{{ ucfirst(str_replace('_', ' ', $r->source)) }}</span></td>
  <td>{{ $r->guest?->fullName() }}<br><span class="mute">{{ $r->guest?->phone }}</span></td>
  <td>{{ $r->rooms->map(fn($x) => $x->roomType?->name.($x->room ? ' · '.$x->room->number : ''))->join(', ') }}</td>
  <td style="white-space:nowrap">{{ $r->arrival->format('d M') }} → {{ $r->departure->format('d M') }}<br><span class="mute">{{ $r->nights() }} night{{ $r->nights() > 1 ? 's' : '' }}</span></td>
  <td><span class="pill {{ $r->status }}">{{ str_replace('_', ' ', $r->status) }}</span></td>
  <td class="n">₹{{ number_format($r->grand_total) }}@if($r->balance() > 0)<br><span class="mute">due ₹{{ number_format($r->balance()) }}</span>@endif</td>
</tr>
