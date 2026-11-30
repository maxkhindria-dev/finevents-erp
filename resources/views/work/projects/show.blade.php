@extends('layouts.app')

@section('title', $project->code)

@section('content')
    <a href="{{ route('projects.index') }}" class="small">&larr; Projects</a>
    <div class="d-flex justify-content-between align-items-center mt-2 flex-wrap gap-2">
        <h1 class="h3 mb-0">{{ $project->code }} · {{ $project->name }}</h1>
        @can('update', $project)<a href="{{ route('projects.edit', $project) }}" class="btn btn-outline-primary">Edit</a>@endcan
    </div>
    <p class="text-muted">
        <a href="{{ route('clients.show', $project->client) }}">{{ $project->client?->name }}</a> · {{ $project->entity?->name }} ·
        {{ $project->starts_on?->toDateString() ?? 'no date' }}{{ $project->ends_on ? ' to '.$project->ends_on->toDateString() : '' }} ·
        {{ $project->venue ?? 'no venue' }} · {{ ucfirst($project->status->value) }}
        @if ($project->drive_folder_id) · <a href="https://drive.google.com/drive/folders/{{ $project->drive_folder_id }}" target="_blank" rel="noopener noreferrer">Drive folder</a>@endif
    </p>

    <div class="row g-4">
        <div class="col-lg-7">
            <h2 class="h5">Project team</h2>
            @can('manageMembers', $project)
                <form method="POST" action="{{ route('projects.members', $project) }}">
                    @csrf @method('PUT')
                    <label for="members" class="visually-hidden">Project team</label>
                    <select id="members" name="members[]" multiple size="10" class="form-select mb-2">
                        @foreach ($candidates as $person)
                            <option value="{{ $person->id }}" @selected($members->contains('id', $person->id))>{{ $person->full_name }}{{ $person->isFreelancer() ? ' (freelancer)' : '' }}</option>
                        @endforeach
                    </select>
                    <div class="form-text mb-2">Being on the team is what lets a User or freelancer see this project. Hold Ctrl (Windows) or Cmd (Mac) to pick several.</div>
                    <button type="submit" class="btn btn-primary">Save team</button>
                </form>
            @else
                <ul>@forelse ($members as $m)<li>{{ $m->full_name }}</li>@empty<li class="text-muted">No one yet.</li>@endforelse</ul>
            @endcan
        </div>

        @if ($canSeeBudget)
            <div class="col-lg-5">
                <div class="card">
                    <div class="card-body">
                        <h2 class="h5">Budget <span class="badge text-bg-warning">Restricted</span></h2>
                        <p class="display-6 mb-3">{{ $financial?->budget !== null ? number_format((float) $financial->budget, 2).' '.$project->entity?->currency : 'Not set' }}</p>
                        @if ($canEditBudget)
                            <form method="POST" action="{{ route('projects.budget', $project) }}" class="d-flex gap-2">
                                @csrf @method('PUT')
                                <label for="budget" class="visually-hidden">Budget</label>
                                <input id="budget" name="budget" type="number" min="0" step="0.01" value="{{ $financial?->budget }}" class="form-control" required>
                                <button type="submit" class="btn btn-primary">Save</button>
                            </form>
                        @endif
                        <p class="small text-muted mt-2 mb-0">Only people with the deal-values permission for {{ $project->entity?->name }} see this. It's stored encrypted.</p>
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection
