@if($rows->isEmpty())
<p class="empty">{{ $empty ?? 'None.' }}</p>
@else
<div class="scroll"><table>
<thead><tr><th>Booking</th><th>Guest</th><th>Room</th><th>Dates</th><th>Status</th><th class="n">Total</th></tr></thead>
<tbody>@foreach($rows as $r) @include('staff._resrow') @endforeach</tbody>
</table></div>
@endif
