@extends('layouts.app')

@section('title', $project->exists ? 'Edit project' : 'New project')

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-7">
            <h1 class="h3 mb-3">{{ $project->exists ? 'Edit '.$project->code : 'New project' }}</h1>
            <form method="POST" action="{{ $project->exists ? route('projects.update', $project) : route('projects.store') }}" class="card card-body">
                @csrf
                @if ($project->exists) @method('PUT') @endif
                @unless ($project->exists)
                    <label for="client_id" class="form-label fw-bold">Client</label>
                    <select id="client_id" name="client_id" class="form-select mb-1" required>
                        @foreach ($clients as $client)<option value="{{ $client->id }}" @selected(old('client_id', $project->client_id) == $client->id)>{{ $client->name }} ({{ $client->entity?->code }})</option>@endforeach
                    </select>
                    <div class="form-text mb-3">The project belongs to the client's FinEvents entity. Its code (e.g. FR-2026-001) is created automatically.</div>
                @endunless
                <label for="name" class="form-label fw-bold">Event name</label>
                <input id="name" name="name" value="{{ old('name', $project->name) }}" required maxlength="160" class="form-control mb-3">
                <div class="row">
                    <div class="col-md-6 mb-3"><label for="starts_on" class="form-label fw-bold">Starts</label><input id="starts_on" name="starts_on" type="date" value="{{ old('starts_on', $project->starts_on?->toDateString()) }}" class="form-control"></div>
                    <div class="col-md-6 mb-3"><label for="ends_on" class="form-label fw-bold">Ends</label><input id="ends_on" name="ends_on" type="date" value="{{ old('ends_on', $project->ends_on?->toDateString()) }}" class="form-control"></div>
                </div>
                <label for="venue" class="form-label fw-bold">Venue</label>
                <input id="venue" name="venue" value="{{ old('venue', $project->venue) }}" maxlength="160" class="form-control mb-3">
                @if ($project->exists)
                    <label for="status" class="form-label fw-bold">Status</label>
                    <select id="status" name="status" class="form-select mb-3">
                        @foreach (\App\Enums\ProjectStatus::cases() as $s)<option value="{{ $s->value }}" @selected($project->status === $s)>{{ ucfirst($s->value) }}</option>@endforeach
                    </select>
                @endif
                <label for="drive_folder_id" class="form-label fw-bold">Google Drive folder ID <span class="fw-normal text-muted">(optional)</span></label>
                <input id="drive_folder_id" name="drive_folder_id" value="{{ old('drive_folder_id', $project->drive_folder_id) }}" maxlength="120" class="form-control mb-1">
                <div class="form-text mb-3">The letters and numbers after <code>/folders/</code> in the folder's link.</div>
                @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
                <button type="submit" class="btn btn-primary">Save</button>
            </form>
        </div>
    </div>
@endsection
