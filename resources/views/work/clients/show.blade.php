@extends('layouts.app')

@section('title', $client->name)

@section('content')
    <a href="{{ route('clients.index') }}" class="small">&larr; Clients</a>
    <div class="d-flex justify-content-between align-items-center mt-2 flex-wrap gap-2">
        <h1 class="h3 mb-0">{{ $client->name }}</h1>
        <div class="d-flex gap-2">
            @can('update', $client)<a href="{{ route('clients.edit', $client) }}" class="btn btn-outline-primary">Edit</a>@endcan
            @can('create', [\App\Models\Project::class, $client->entity])<a href="{{ route('projects.create', ['client' => $client->id]) }}" class="btn btn-secondary">New project</a>@endcan
        </div>
    </div>
    <p class="text-muted">{{ $client->sector ?? 'No sector' }} · {{ $client->entity?->name }}</p>
    @if ($client->notes)<div class="card card-body mb-4">{{ $client->notes }}</div>@endif

    <div class="row g-4">
        <div class="col-lg-7">
            <h2 class="h5">Projects</h2>
            <ul class="list-group">
                @forelse ($projects as $project)
                    <li class="list-group-item d-flex justify-content-between">
                        <a href="{{ route('projects.show', $project) }}">{{ $project->code }} · {{ $project->name }}</a>
                        <span class="text-muted small">{{ $project->starts_on?->toDateString() }} · {{ ucfirst($project->status->value) }}</span>
                    </li>
                @empty
                    <li class="list-group-item text-muted">No projects you can see.</li>
                @endforelse
            </ul>
        </div>
        <div class="col-lg-5">
            <h2 class="h5">Client access</h2>
            <p class="small text-muted">People on any of this client's projects can already see it. Add others here (for example, someone preparing a pitch).</p>
            @can('update', $client)
                <form method="POST" action="{{ route('clients.members', $client) }}">
                    @csrf @method('PUT')
                    <label for="members" class="visually-hidden">People with access</label>
                    <select id="members" name="members[]" multiple size="8" class="form-select mb-2">
                        @foreach ($candidates as $person)
                            <option value="{{ $person->id }}" @selected($members->contains('id', $person->id))>{{ $person->full_name }}</option>
                        @endforeach
                    </select>
                    <div class="form-text mb-2">Hold Ctrl (Windows) or Cmd (Mac) to pick several people.</div>
                    <button type="submit" class="btn btn-primary">Save access</button>
                </form>
            @else
                <ul>@forelse ($members as $m)<li>{{ $m->full_name }}</li>@empty<li class="text-muted">No one added directly.</li>@endforelse</ul>
            @endcan
        </div>
    </div>
@endsection
