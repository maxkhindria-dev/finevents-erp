@extends('layouts.app')

@section('title', 'Access review')

@section('content')
    <h1 class="h3 mb-1">Access review {{ $period }}</h1>
    <p class="text-muted">Once a quarter, check that every account below still needs the access it has. Change anything that's wrong on the person's page, then sign off here.</p>

    @if ($signedOff)
        <div class="alert alert-success">
            Signed off by {{ $signedOff->reviewer?->full_name }} on {{ $signedOff->signed_at->toDateString() }}.
            <a href="{{ route('access-review.show', $signedOff) }}">See the frozen copy</a>.
        </div>
    @endif

    @php $flagged = collect($rows)->filter(fn ($r) => $r['flags'] !== [])->count(); @endphp
    <p><strong>{{ count($rows) }}</strong> accounts · <strong class="{{ $flagged ? 'text-danger' : '' }}">{{ $flagged }}</strong> flagged for a closer look</p>

    <div class="table-responsive">
        <table class="table table-sm align-middle bg-white small">
            <thead><tr><th>Person</th><th>Role</th><th>Entity</th><th>Type</th><th>Sensitive permissions</th><th>Last sign-in</th><th>Check</th></tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr class="{{ $row['flags'] ? 'table-warning' : '' }}">
                        <td><a href="{{ route('people.show', $row['id']) }}">{{ $row['name'] }}</a><div class="text-muted">{{ $row['email'] }}</div></td>
                        <td>{{ $row['role'] }}</td>
                        <td>{{ $row['entity'] }}{{ $row['extra_entities'] ? ' + '.implode(', ', $row['extra_entities']) : '' }}</td>
                        <td>{{ $row['type'] }}{{ $row['status'] !== 'Active' ? ' · '.$row['status'] : '' }}</td>
                        <td>{{ $row['sensitive'] ? implode('; ', $row['sensitive']) : '—' }}</td>
                        <td>{{ $row['last_sign_in'] ?? 'Never' }}</td>
                        <td>@foreach ($row['flags'] as $flag)<div class="text-danger">{{ $flag }}</div>@endforeach</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @unless ($signedOff)
        @can('create', \App\Models\AccessReview::class)
            <form method="POST" action="{{ route('access-review.store') }}" class="card card-body mt-3">
                @csrf
                <h2 class="h5">Sign off {{ $period }}</h2>
                <label for="notes" class="form-label">Notes <span class="text-muted">(optional: what you changed or chased)</span></label>
                <textarea id="notes" name="notes" rows="2" maxlength="2000" class="form-control mb-2">{{ old('notes') }}</textarea>
                <div class="form-check mb-2">
                    <input class="form-check-input @error('confirm') is-invalid @enderror" type="checkbox" name="confirm" value="1" id="confirm-review" required>
                    <label class="form-check-label" for="confirm-review">I have reviewed every account above, and access is correct or has been corrected.</label>
                    @error('confirm')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div><button type="submit" class="btn btn-primary">Sign off the review</button></div>
            </form>
        @endcan
    @endunless

    @if ($history->isNotEmpty())
        <h2 class="h5 mt-4">Previous reviews</h2>
        <ul>
            @foreach ($history as $review)
                <li><a href="{{ route('access-review.show', $review) }}">{{ $review->period }}</a> — signed off by {{ $review->reviewer?->full_name }} on {{ $review->signed_at->toDateString() }}</li>
            @endforeach
        </ul>
    @endif
@endsection
