@extends('layouts.app')

@section('title', 'Deals')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h1 class="h3 mb-0">Deals</h1>
        @if ($canCreate)<a href="{{ route('deals.create') }}" class="btn btn-secondary">Add a deal</a>@endif
    </div>
    <form method="GET" class="row g-2 mb-3" role="search">
        <div class="col-md-7">
            <label for="q" class="visually-hidden">Search deals</label>
            <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Search by deal or company">
        </div>
        <div class="col-md-3">
            <label for="stage" class="visually-hidden">Stage</label>
            <select id="stage" name="stage" class="form-select">
                <option value="">All stages</option>
                @foreach ($stages as $stage)<option value="{{ $stage->id }}" @selected(($filters['stage'] ?? null) == $stage->id)>{{ $stage->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-2"><button class="btn btn-outline-primary w-100">Filter</button></div>
    </form>
    <div class="table-responsive">
        <table class="table table-hover bg-white align-middle">
            <thead><tr><th>Deal</th><th>Company</th><th>Stage</th><th>Value</th><th>Owner</th><th>Next step</th></tr></thead>
            <tbody>
                @forelse ($deals as $deal)
                    @php($money = $values->get($deal->id))
                    <tr>
                        <td><a href="{{ route('deals.show', $deal) }}">{{ $deal->title }}</a></td>
                        <td>@if ($deal->client)<a href="{{ route('clients.show', $deal->client) }}">{{ $deal->client->name }}</a>@endif</td>
                        <td>{{ $deal->stage?->name }}</td>
                        <td>@include('crm.deals._value', ['money' => $money])</td>
                        <td>{{ $names->get($deal->owner_person_id) ?? '—' }}</td>
                        <td>
                            {{ $deal->next_step ?? '—' }}
                            @if ($deal->next_step_on)<span class="small {{ $deal->next_step_on->isPast() && $deal->stage?->isOpen() ? 'text-danger fw-bold' : 'text-muted' }}">{{ $deal->next_step_on->toDateString() }}</span>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted">No deals to show.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $deals->links('pagination::bootstrap-5') }}
@endsection
