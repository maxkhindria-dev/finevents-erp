@extends('layouts.app')

@section('title', $client->exists ? 'Edit client' : 'Add a client')

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-7">
            <h1 class="h3 mb-3">{{ $client->exists ? 'Edit '.$client->name : 'Add a client' }}</h1>
            <form method="POST" action="{{ $client->exists ? route('clients.update', $client) : route('clients.store') }}" class="card card-body">
                @csrf
                @if ($client->exists) @method('PUT') @endif
                @unless ($client->exists)
                    <label for="entity_id" class="form-label fw-bold">FinEvents entity</label>
                    <select id="entity_id" name="entity_id" class="form-select mb-3" required>
                        @foreach ($entities as $entity)<option value="{{ $entity->id }}" @selected(old('entity_id') == $entity->id)>{{ $entity->name }}</option>@endforeach
                    </select>
                @endunless
                <label for="name" class="form-label fw-bold">Company name</label>
                <input id="name" name="name" value="{{ old('name', $client->name) }}" required maxlength="160" class="form-control mb-3 @error('name') is-invalid @enderror">
                <label for="sector" class="form-label fw-bold">Sector</label>
                <input id="sector" name="sector" value="{{ old('sector', $client->sector) }}" maxlength="80" class="form-control mb-3" placeholder="e.g. Bank, Asset manager">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label for="status" class="form-label fw-bold">Status</label>
                        <select id="status" name="status" class="form-select">
                            @foreach (\App\Models\Client::STATUSES as $status)<option value="{{ $status }}" @selected(old('status', $client->status ?? 'prospect') === $status)>{{ ucfirst($status) }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="source" class="form-label fw-bold">Source</label>
                        <input id="source" name="source" value="{{ old('source', $client->source) }}" maxlength="40" class="form-control" placeholder="e.g. Referral, Conference">
                    </div>
                </div>
                <label for="website" class="form-label fw-bold">Website</label>
                <input id="website" name="website" type="url" value="{{ old('website', $client->website) }}" maxlength="255" class="form-control mb-3 @error('website') is-invalid @enderror" placeholder="https://…">
                <label for="linkedin_url" class="form-label fw-bold">LinkedIn</label>
                <input id="linkedin_url" name="linkedin_url" type="url" value="{{ old('linkedin_url', $client->linkedin_url) }}" maxlength="255" class="form-control mb-3 @error('linkedin_url') is-invalid @enderror" placeholder="https://www.linkedin.com/company/…">
                <label for="notes" class="form-label fw-bold">Notes</label>
                <textarea id="notes" name="notes" rows="4" maxlength="5000" class="form-control mb-3">{{ old('notes', $client->notes) }}</textarea>
                @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
                <button type="submit" class="btn btn-primary">Save</button>
            </form>
        </div>
    </div>
@endsection
