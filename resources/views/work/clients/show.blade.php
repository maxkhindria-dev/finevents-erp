@extends('layouts.app')

@section('title', $client->name)

@section('content')
    <a href="{{ route('clients.index') }}" class="small">&larr; Clients</a>
    <div class="d-flex justify-content-between align-items-center mt-2 flex-wrap gap-2">
        <h1 class="h3 mb-0">{{ $client->name }}</h1>
        <div class="d-flex gap-2">
            @can('update', $client)<a href="{{ route('clients.edit', $client) }}" class="btn btn-outline-primary">Edit</a>@endcan
            @can('create', [\App\Models\Contact::class, $client])<a href="{{ route('contacts.create', ['client' => $client->id]) }}" class="btn btn-outline-primary">Add contact</a>@endcan
            @can('create', [\App\Models\Deal::class, $client])<a href="{{ route('deals.create', ['client' => $client->id]) }}" class="btn btn-outline-primary">Add deal</a>@endcan
            @can('create', [\App\Models\Project::class, $client->entity])<a href="{{ route('projects.create', ['client' => $client->id]) }}" class="btn btn-secondary">New project</a>@endcan
        </div>
    </div>
    <p class="text-muted">
        <span class="badge text-bg-light border">{{ ucfirst($client->status) }}</span>
        {{ $client->sector ?? 'No sector' }} · {{ $client->entity?->name }}
        @if ($client->website) · <a href="{{ $client->website }}" rel="noopener noreferrer" target="_blank">Website</a>@endif
        @if ($client->linkedin_url) · <a href="{{ $client->linkedin_url }}" rel="noopener noreferrer" target="_blank">LinkedIn</a>@endif
    </p>
    <p class="small mb-3"><strong>Owner:</strong> {{ $names->get($client->owner_person_id) ?? 'none yet' }}
        @if ($coOwnerIds->isNotEmpty()) · <strong>Co-owners:</strong> {{ $coOwnerIds->map(fn ($id) => $names->get($id))->filter()->sort()->join(', ') }}@endif
    </p>
    @if ($client->notes)<div class="card card-body mb-4">{{ $client->notes }}</div>@endif

    <div class="row g-4">
        <div class="col-lg-7">
            <h2 class="h5">Deals</h2>
            <ul class="list-group mb-4">
                @forelse ($deals as $deal)
                    <li class="list-group-item d-flex justify-content-between flex-wrap gap-2">
                        <a href="{{ route('deals.show', $deal) }}">{{ $deal->title }}</a>
                        <span class="text-muted small">{{ $deal->stage?->name }} · @include('crm.deals._value', ['money' => $values->get($deal->id)])</span>
                    </li>
                @empty
                    <li class="list-group-item text-muted">No deals yet.</li>
                @endforelse
            </ul>
            <h2 class="h5">Contacts</h2>
            <ul class="list-group mb-4">
                @forelse ($contacts as $contact)
                    <li class="list-group-item d-flex justify-content-between flex-wrap gap-2">
                        <a href="{{ route('contacts.show', $contact) }}">{{ $contact->full_name }}</a>
                        <span class="text-muted small">{{ $contact->job_title }}</span>
                    </li>
                @empty
                    <li class="list-group-item text-muted">No contacts yet.</li>
                @endforelse
            </ul>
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
            @can('update', $client)
                <h2 class="h5">Owner and co-owners</h2>
                <p class="small text-muted">They always see this client and get its follow-up reminders.</p>
                <form method="POST" action="{{ route('clients.owners', $client) }}" class="mb-4">
                    @csrf @method('PUT')
                    <label for="owner_person_id" class="form-label fw-bold">Owner</label>
                    <select id="owner_person_id" name="owner_person_id" class="form-select mb-2">
                        <option value="">No owner</option>
                        @foreach ($candidates as $person)<option value="{{ $person->id }}" @selected($client->owner_person_id === $person->id)>{{ $person->full_name }}</option>@endforeach
                    </select>
                    <label for="co_owners" class="form-label fw-bold">Co-owners</label>
                    <select id="co_owners" name="co_owners[]" multiple size="5" class="form-select mb-2">
                        @foreach ($candidates as $person)<option value="{{ $person->id }}" @selected($coOwnerIds->contains($person->id))>{{ $person->full_name }}</option>@endforeach
                    </select>
                    <button type="submit" class="btn btn-primary">Save owners</button>
                </form>
            @endcan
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
