@extends('layouts.app')

@section('title', 'Contacts')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h1 class="h3 mb-0">Contacts</h1>
        @if ($canCreate)<a href="{{ route('contacts.create') }}" class="btn btn-secondary">Add a contact</a>@endif
    </div>
    <form method="GET" class="mb-3" role="search">
        <label for="q" class="visually-hidden">Search contacts</label>
        <input id="q" name="q" type="search" value="{{ $search }}" class="form-control" placeholder="Search by name, email or company">
    </form>
    <div class="table-responsive">
        <table class="table table-hover bg-white align-middle">
            <thead><tr><th>Name</th><th>Job title</th><th>Company</th><th>Email</th></tr></thead>
            <tbody>
                @forelse ($contacts as $contact)
                    <tr>
                        <td><a href="{{ route('contacts.show', $contact) }}">{{ $contact->full_name }}</a>@if ($contact->opted_out) <span class="badge text-bg-light border">Do not contact</span>@endif</td>
                        <td>{{ $contact->job_title ?? '—' }}</td>
                        <td>@if ($contact->client)<a href="{{ route('clients.show', $contact->client) }}">{{ $contact->client->name }}</a>@endif</td>
                        <td>{{ $contact->email ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-muted">No contacts to show.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $contacts->links('pagination::bootstrap-5') }}
@endsection
