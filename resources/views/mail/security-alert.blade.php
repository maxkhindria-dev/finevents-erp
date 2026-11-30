{{ $summary }}

@foreach ($details as $label => $value)
- {{ $label }}: {{ $value }}
@endforeach

If you did not expect this, act now: check the audit log in FinEvents ERP and follow the incident response plan.

FinEvents ERP — automatic security alert ({{ config('app.env') }})
