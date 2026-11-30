@extends('layouts.app')

@section('title', 'Projects')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h1 class="h3 mb-0">Projects</h1>
        @if ($canCreate)<a href="{{ route('projects.create') }}" class="btn btn-secondary">New project</a>@endif
    </div>
    <form method="GET" class="row g-2 mb-3" role="search">
        <div class="col-md-6"><label for="q" class="visually-hidden">Search</label><input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Search by name or code"></div>
        <div class="col-md-3">
            <label for="status" class="visually-hidden">Status</label>
            <select id="status" name="status" class="form-select">
                <option value="">Any status</option>
                @foreach (\App\Enums\ProjectStatus::cases() as $s)<option value="{{ $s->value }}" @selected(($filters['status'] ?? '') === $s->value)>{{ ucfirst($s->value) }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3"><button class="btn btn-primary w-100" type="submit">Filter</button></div>
    </form>
    <div class="table-responsive">
        <table class="table table-hover bg-white align-middle">
            <thead><tr><th>Code</th><th>Project</th><th>Client</th><th>Starts</th><th>Venue</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($projects as $project)
                    <tr>
                        <td class="text-nowrap"><a href="{{ route('projects.show', $project) }}">{{ $project->code }}</a></td>
                        <td>{{ $project->name }}</td>
                        <td>{{ $project->client?->name }}</td>
                        <td>{{ $project->starts_on?->toDateString() ?? '—' }}</td>
                        <td>{{ $project->venue ?? '—' }}</td>
                        <td>{{ ucfirst($project->status->value) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted">No projects to show.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $projects->links('pagination::bootstrap-5') }}
@endsection
