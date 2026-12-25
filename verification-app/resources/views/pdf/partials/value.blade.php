{{-- A blank value prints "Not stated": the payer didn't give it, which is not the same as 0 or "None". --}}
@if ($value === null)
<span class="muted">Not stated</span>
@else
{!! nl2br(e($value), false) !!}
@endif
