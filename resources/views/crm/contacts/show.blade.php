@extends('layouts.app')

@section('title', $contact->full_name)

@section('content')
    <a href="{{ route('contacts.index') }}" class="small">&larr; Contacts</a>
    <div class="d-flex justify-content-between align-items-center mt-2 flex-wrap gap-2">
        <h1 class="h3 mb-0">{{ $contact->full_name }}</h1>
        @can('update', $contact)<a href="{{ route('contacts.edit', $contact) }}" class="btn btn-outline-primary">Edit</a>@endcan
    </div>
    <p class="text-muted">
        {{ $contact->job_title ?? 'No job title' }} ·
        @if ($contact->client)<a href="{{ route('clients.show', $contact->client) }}">{{ $contact->client->name }}</a>@endif
    </p>
    @if ($contact->opted_out)<div class="alert alert-warning">This person has asked not to be contacted.</div>@endif
    @if ($duplicates->isNotEmpty())
        <div class="alert alert-info">Same email also used by:
            @foreach ($duplicates as $other)<a href="{{ route('contacts.show', $other) }}">{{ $other->full_name }}</a> ({{ $other->client?->name }})@if (! $loop->last), @endif @endforeach
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-5">
            <dl class="card card-body mb-0">
                <dt>Email</dt><dd>@if ($contact->email)<a href="mailto:{{ $contact->email }}">{{ $contact->email }}</a>@else — @endif</dd>
                <dt>Phone</dt><dd>{{ $contact->phone ?? '—' }}</dd>
                <dt>LinkedIn</dt><dd>@if ($contact->linkedin_url)<a href="{{ $contact->linkedin_url }}" rel="noopener noreferrer" target="_blank">Profile</a>@else — @endif</dd>
                <dt>Relationship owner</dt><dd class="mb-0">{{ $names->get($contact->owner_person_id) ?? '—' }}</dd>
            </dl>
            @if ($contact->notes)<div class="card card-body mt-3">{{ $contact->notes }}</div>@endif
        </div>
        <div class="col-lg-7">
            <h2 class="h5">Deals with {{ $contact->client?->name }}</h2>
            <ul class="list-group">
                @forelse ($deals as $deal)
                    <li class="list-group-item d-flex justify-content-between">
                        <a href="{{ route('deals.show', $deal) }}">{{ $deal->title }}</a>
                        <span class="text-muted small">{{ $deal->stage?->name }}</span>
                    </li>
                @empty
                    <li class="list-group-item text-muted">No deals you can see.</li>
                @endforelse
            </ul>
            <p class="small text-muted mt-3">Emails with this contact will appear here once Gmail logging arrives (step 2d).</p>
        </div>
    </div>
@endsection
