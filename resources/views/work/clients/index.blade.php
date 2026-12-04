@extends('layouts.app')

@section('title', 'Clients')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h1 class="h3 mb-0">Clients</h1>
        @if ($canCreate)<a href="{{ route('clients.create') }}" class="btn btn-secondary">Add a client</a>@endif
    </div>
    <form method="GET" class="mb-3" role="search">
        <label for="q" class="visually-hidden">Search clients</label>
        <input id="q" name="q" type="search" value="{{ $search }}" class="form-control" placeholder="Search by name">
    </form>
    <div class="table-responsive">
        <table class="table table-hover bg-white align-middle">
            <thead><tr><th>Client</th><th>Status</th><th>Sector</th><th>Entity</th><th>Projects you can see</th></tr></thead>
            <tbody>
                @forelse ($clients as $client)
                    <tr>
                        <td><a href="{{ route('clients.show', $client) }}">{{ $client->name }}</a></td>
                        <td>{{ ucfirst($client->status) }}</td>
                        <td>{{ $client->sector ?? '—' }}</td>
                        <td>{{ $client->entity?->code }}</td>
                        <td>{{ $client->projects_count }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted">No clients to show.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $clients->links('pagination::bootstrap-5') }}
@endsection
