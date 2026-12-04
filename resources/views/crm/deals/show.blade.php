@extends('layouts.app')

@section('title', $deal->title)

@section('content')
    <a href="{{ route('deals.index') }}" class="small">&larr; Deals</a>
    <div class="d-flex justify-content-between align-items-center mt-2 flex-wrap gap-2">
        <h1 class="h3 mb-0">{{ $deal->title }}</h1>
        @can('update', $deal)<a href="{{ route('deals.edit', $deal) }}" class="btn btn-outline-primary">Edit</a>@endcan
    </div>
    <p class="text-muted">
        @if ($deal->client)<a href="{{ route('clients.show', $deal->client) }}">{{ $deal->client->name }}</a> · @endif
        <span class="badge text-bg-light border">{{ $deal->stage?->name }}</span>
    </p>

    <div class="row g-4">
        <div class="col-lg-5">
            <dl class="card card-body mb-0">
                <dt>Owner</dt><dd>{{ $names->get($deal->owner_person_id) ?? '—' }}</dd>
                <dt>Expected</dt><dd>{{ $deal->expected_on?->toDateString() ?? '—' }}</dd>
                <dt>Next step</dt>
                <dd>{{ $deal->next_step ?? '—' }} @if ($deal->next_step_on)<span class="{{ $deal->next_step_on->isPast() && $deal->stage?->isOpen() ? 'text-danger fw-bold' : 'text-muted' }}">({{ $deal->next_step_on->toDateString() }})</span>@endif</dd>
                <dt>Event</dt><dd class="mb-0">@if ($deal->project)<a href="{{ route('projects.show', $deal->project) }}">{{ $deal->project->code }} · {{ $deal->project->name }}</a>@else — @endif</dd>
            </dl>
        </div>
        <div class="col-lg-7">
            @if ($financial)
                <div class="card card-body mb-3">
                    <h2 class="h5">Value and margin <span class="badge text-bg-light border">Restricted</span></h2>
                    <dl class="row mb-0">
                        <dt class="col-sm-5">Value</dt><dd class="col-sm-7">@include('crm.deals._value', ['money' => $financial])</dd>
                        <dt class="col-sm-5">Probability</dt><dd class="col-sm-7">{{ $financial->probability !== null ? $financial->probability.'%' : '—' }}</dd>
                        <dt class="col-sm-5">Expected margin</dt><dd class="col-sm-7 mb-0">{{ $financial->expected_margin !== null ? $financial->expected_margin.'%' : '—' }}</dd>
                    </dl>
                </div>
            @endif
            <h2 class="h5">Contacts at {{ $deal->client?->name }}</h2>
            <ul class="list-group">
                @forelse ($contacts as $contact)
                    <li class="list-group-item"><a href="{{ route('contacts.show', $contact) }}">{{ $contact->full_name }}</a> <span class="text-muted small">{{ $contact->job_title }}</span></li>
                @empty
                    <li class="list-group-item text-muted">No contacts yet.</li>
                @endforelse
            </ul>
        </div>
    </div>
@endsection
