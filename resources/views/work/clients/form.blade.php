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
                <label for="notes" class="form-label fw-bold">Notes</label>
                <textarea id="notes" name="notes" rows="4" maxlength="5000" class="form-control mb-3">{{ old('notes', $client->notes) }}</textarea>
                @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
                <button type="submit" class="btn btn-primary">Save</button>
            </form>
        </div>
    </div>
@endsection
