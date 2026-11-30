@extends('layouts.app')

@section('title', 'Access review '.$review->period)

@section('content')
    <a href="{{ route('access-review.index') }}" class="small">&larr; Access review</a>
    <h1 class="h3 mt-2 mb-1">Access review {{ $review->period }} (frozen copy)</h1>
    <p class="text-muted">Signed off by {{ $review->reviewer?->full_name }} on {{ $review->signed_at->format('Y-m-d H:i') }} UTC. This is exactly what was reviewed; it can't be changed.</p>
    @if ($review->notes)<div class="alert alert-light">{{ $review->notes }}</div>@endif

    <div class="table-responsive">
        <table class="table table-sm bg-white small">
            <thead><tr><th>Person</th><th>Role</th><th>Entity</th><th>Type</th><th>Sensitive permissions</th><th>Last sign-in</th><th>Flags</th></tr></thead>
            <tbody>
                @foreach ($review->snapshot as $row)
                    <tr>
                        <td>{{ $row['name'] }}<div class="text-muted">{{ $row['email'] }}</div></td>
                        <td>{{ $row['role'] }}</td>
                        <td>{{ $row['entity'] }}{{ $row['extra_entities'] ? ' + '.implode(', ', $row['extra_entities']) : '' }}</td>
                        <td>{{ $row['type'] }}</td>
                        <td>{{ $row['sensitive'] ? implode('; ', $row['sensitive']) : '—' }}</td>
                        <td>{{ $row['last_sign_in'] ?? 'Never' }}</td>
                        <td>{{ implode('; ', $row['flags']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
