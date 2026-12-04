@extends('layouts.app')

@section('title', $contact->exists ? 'Edit contact' : 'Add a contact')

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-7">
            <h1 class="h3 mb-3">{{ $contact->exists ? 'Edit '.$contact->full_name : 'Add a contact' }}</h1>
            <form method="POST" action="{{ $contact->exists ? route('contacts.update', $contact) : route('contacts.store') }}" class="card card-body">
                @csrf
                @if ($contact->exists) @method('PUT') @endif
                @unless ($contact->exists)
                    <label for="client_id" class="form-label fw-bold">Company</label>
                    <select id="client_id" name="client_id" class="form-select mb-3" required>
                        @foreach ($clients as $client)<option value="{{ $client->id }}" @selected(old('client_id', $selectedClient) == $client->id)>{{ $client->name }}</option>@endforeach
                    </select>
                @endunless
                <label for="full_name" class="form-label fw-bold">Name</label>
                <input id="full_name" name="full_name" value="{{ old('full_name', $contact->full_name) }}" required maxlength="160" class="form-control mb-3 @error('full_name') is-invalid @enderror">
                <label for="job_title" class="form-label fw-bold">Job title</label>
                <input id="job_title" name="job_title" value="{{ old('job_title', $contact->job_title) }}" maxlength="120" class="form-control mb-3">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label for="email" class="form-label fw-bold">Email</label>
                        <input id="email" name="email" type="email" value="{{ old('email', $contact->email) }}" maxlength="190" class="form-control @error('email') is-invalid @enderror">
                    </div>
                    <div class="col-md-6">
                        <label for="phone" class="form-label fw-bold">Phone</label>
                        <input id="phone" name="phone" value="{{ old('phone', $contact->phone) }}" maxlength="40" class="form-control @error('phone') is-invalid @enderror">
                    </div>
                </div>
                <label for="linkedin_url" class="form-label fw-bold">LinkedIn</label>
                <input id="linkedin_url" name="linkedin_url" type="url" value="{{ old('linkedin_url', $contact->linkedin_url) }}" maxlength="255" class="form-control mb-3 @error('linkedin_url') is-invalid @enderror" placeholder="https://www.linkedin.com/in/…">
                <label for="owner_person_id" class="form-label fw-bold">Relationship owner at FinEvents</label>
                <select id="owner_person_id" name="owner_person_id" class="form-select mb-3">
                    <option value="">No one yet</option>
                    @foreach ($people as $person)<option value="{{ $person->id }}" @selected(old('owner_person_id', $contact->owner_person_id) == $person->id)>{{ $person->full_name }}</option>@endforeach
                </select>
                <div class="form-check mb-3">
                    <input type="hidden" name="opted_out" value="0">
                    <input class="form-check-input" type="checkbox" id="opted_out" name="opted_out" value="1" @checked(old('opted_out', $contact->opted_out))>
                    <label class="form-check-label" for="opted_out">Asked not to be contacted</label>
                </div>
                <label for="notes" class="form-label fw-bold">Notes</label>
                <textarea id="notes" name="notes" rows="4" maxlength="5000" class="form-control mb-3">{{ old('notes', $contact->notes) }}</textarea>
                @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
                <button type="submit" class="btn btn-primary">Save</button>
            </form>
        </div>
    </div>
@endsection
