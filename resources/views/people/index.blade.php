@extends('layouts.app')

@section('title', 'People')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h1 class="h3 mb-0">People</h1>
        <a href="{{ route('people.invite') }}" class="btn btn-secondary">Invite a person</a>
    </div>

    <form method="GET" action="{{ route('people.index') }}" class="row g-2 mb-3" role="search">
        <div class="col-md-4">
            <label for="q" class="visually-hidden">Search</label>
            <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Name or email">
        </div>
        <div class="col-6 col-md-2">
            <label for="entity" class="visually-hidden">Entity</label>
            <select id="entity" name="entity" class="form-select">
                <option value="">All entities</option>
                @foreach ($entities as $entity)
                    <option value="{{ $entity->code }}" @selected(($filters['entity'] ?? '') === $entity->code)>{{ $entity->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label for="role" class="visually-hidden">Role</label>
            <select id="role" name="role" class="form-select">
                <option value="">All roles</option>
                @foreach (\App\Enums\Role::cases() as $role)
                    <option value="{{ $role->value }}" @selected(($filters['role'] ?? '') === $role->value)>{{ $role->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label for="status" class="visually-hidden">Status</label>
            <select id="status" name="status" class="form-select">
                <option value="">Any status</option>
                @foreach (\App\Enums\PersonStatus::cases() as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ ucfirst($status->value) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2"><button type="submit" class="btn btn-primary w-100">Filter</button></div>
    </form>

    <div class="table-responsive">
        <table class="table table-hover align-middle bg-white">
            <thead>
                <tr><th>Name</th><th>Role</th><th>Entity</th><th>Team</th><th>Type</th><th>Status</th><th>Last sign-in</th></tr>
            </thead>
            <tbody>
                @forelse ($people as $person)
                    <tr>
                        <td><a href="{{ route('people.show', $person) }}">{{ $person->full_name }}</a><div class="small text-muted">{{ $person->email }}</div></td>
                        <td>{{ $person->role->label() }}</td>
                        <td>{{ $person->primaryEntity?->code }}</td>
                        <td>{{ $person->team?->name ?? '—' }}</td>
                        <td>{{ $person->kind === \App\Enums\PersonKind::Freelancer ? 'Freelancer until '.$person->access_expires_at?->toDateString() : 'Employee' }}</td>
                        <td>
                            @if (! $person->isActive())
                                <span class="badge text-bg-danger">{{ $person->status === \App\Enums\PersonStatus::Active ? 'Expired' : ucfirst($person->status->value) }}</span>
                            @else
                                <span class="badge text-bg-light">Active</span>
                            @endif
                        </td>
                        <td>{{ $person->last_login_at?->diffForHumans() ?? 'Never' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">No one matches.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $people->links('pagination::bootstrap-5') }}
@endsection
