{{-- A deal's value, or a dash. Freelancers never receive the figures at all. --}}
@if ($money && $money->value !== null)
    {{ number_format((float) $money->value, 0, '.', ',') }} {{ $money->currency }}
@else
    <span class="text-muted">—</span>
@endif
