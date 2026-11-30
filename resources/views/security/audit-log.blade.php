@extends('layouts.app')

@section('title', 'Audit log')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
        <h1 class="h3 mb-0">Audit log</h1>
        @can('export', \App\Models\AuditEvent::class)
            <a href="{{ route('audit-log.export', array_filter($filters)) }}" class="btn btn-outline-primary">Export as CSV</a>
        @endcan
    </div>
    <p class="text-muted small">Every sign-in, change, permission grant and export. Nobody can edit or delete entries, the Owner included. Times are UTC.</p>

    @if ($lastCheck === null)
        <div class="alert alert-secondary small">The nightly integrity check hasn't run yet.</div>
    @elseif ($lastCheck->intact)
        <div class="alert alert-success small">Integrity check {{ \Illuminate\Support\Carbon::parse($lastCheck->ran_at)->diffForHumans() }}: all {{ number_format($lastCheck->entries_checked) }} entries intact.</div>
    @else
        <div class="alert alert-danger"><strong>Integrity check FAILED</strong> {{ \Illuminate\Support\Carbon::parse($lastCheck->ran_at)->diffForHumans() }}: {{ $lastCheck->problem }} Treat this as a security incident.</div>
    @endif

    <form method="GET" action="{{ route('audit-log.index') }}" class="row g-2 mb-3">
        <div class="col-md-4">
            <label for="category" class="visually-hidden">Type of event</label>
            <select id="category" name="category" class="form-select">
                <option value="">All events</option>
                @foreach ($categories as $prefix => $label)
                    <option value="{{ $prefix }}" @selected($filters['category'] === $prefix)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2"><label for="from" class="visually-hidden">From</label><input id="from" name="from" type="date" value="{{ $filters['from'] }}" class="form-control" title="From"></div>
        <div class="col-6 col-md-2"><label for="to" class="visually-hidden">To</label><input id="to" name="to" type="date" value="{{ $filters['to'] }}" class="form-control" title="To"></div>
        @if ($filters['person'])<input type="hidden" name="person" value="{{ $filters['person'] }}">@endif
        <div class="col-md-2"><button type="submit" class="btn btn-primary w-100">Filter</button></div>
        @if (array_filter($filters))<div class="col-md-2"><a href="{{ route('audit-log.index') }}" class="btn btn-link">Clear</a></div>@endif
    </form>

    <div class="table-responsive">
        <table class="table table-sm align-middle bg-white small">
            <thead><tr><th>#</th><th>When (UTC)</th><th>Who</th><th>What</th><th>About</th><th>Changes</th><th>From</th></tr></thead>
            <tbody>
                @forelse ($events as $event)
                    <tr>
                        <td class="text-muted">{{ $event->seq }}</td>
                        <td class="text-nowrap">{{ substr($event->occurred_at, 0, 19) }}</td>
                        <td>
                            @if ($event->actor_person_id)
                                <a href="{{ route('audit-log.index', ['person' => $event->actor_person_id]) }}">{{ $names[$event->actor_person_id] ?? '#'.$event->actor_person_id }}</a>
                            @else
                                <span class="text-muted">System</span>
                            @endif
                        </td>
                        <td><code>{{ $event->action }}</code></td>
                        <td>
                            @if ($event->target_type === 'person' && $event->target_id)
                                <a href="{{ route('audit-log.index', ['person' => $event->target_id]) }}">{{ $names[$event->target_id] ?? 'person #'.$event->target_id }}</a>
                            @elseif ($event->target_type)
                                {{ str_replace('_', ' ', $event->target_type) }} #{{ $event->target_id }}
                            @endif
                        </td>
                        <td class="text-break">
                            @if ($event->before)<div><span class="text-muted">before</span> {{ \Illuminate\Support\Str::limit($event->before, 200) }}</div>@endif
                            @if ($event->after)<div><span class="text-muted">after</span> {{ \Illuminate\Support\Str::limit($event->after, 200) }}</div>@endif
                        </td>
                        <td class="text-nowrap">{{ $event->ip }}{{ $event->country ? ' · '.$event->country : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">No entries match.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $events->links('pagination::bootstrap-5') }}
@endsection
