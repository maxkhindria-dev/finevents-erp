@extends('layouts.app')

@section('title', 'Invite a person')

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-7">
            <h1 class="h3 mb-1">Invite a person</h1>
            <p class="text-muted">They sign in with their FinEvents Google account. Everyone starts as a <strong>User with no project access</strong>; give more access afterwards, on their page.</p>

            <form method="POST" action="{{ route('people.store') }}" class="card card-body">
                @csrf
                <div class="mb-3">
                    <label for="email" class="form-label fw-bold">FinEvents email address</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required class="form-control @error('email') is-invalid @enderror" placeholder="name{{ '@'.$domain }}">
                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label for="full_name" class="form-label fw-bold">Full name</label>
                    <input id="full_name" name="full_name" type="text" value="{{ old('full_name') }}" required maxlength="120" class="form-control @error('full_name') is-invalid @enderror">
                    @error('full_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="entity_id" class="form-label fw-bold">Entity</label>
                        <select id="entity_id" name="entity_id" class="form-select" required>
                            @foreach ($entities as $entity)
                                <option value="{{ $entity->id }}" @selected(old('entity_id') == $entity->id)>{{ $entity->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="team_id" class="form-label fw-bold">Team <span class="fw-normal text-muted">(optional)</span></label>
                        <select id="team_id" name="team_id" class="form-select">
                            <option value="">No team</option>
                            @foreach ($teams as $team)
                                <option value="{{ $team->id }}" @selected(old('team_id') == $team->id)>{{ $team->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <fieldset class="mb-3">
                    <legend class="form-label fw-bold fs-6">Type</legend>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="kind" id="kind-employee" value="employee" @checked(old('kind', 'employee') === 'employee')>
                        <label class="form-check-label" for="kind-employee">Employee</label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="kind" id="kind-freelancer" value="freelancer" @checked(old('kind') === 'freelancer')>
                        <label class="form-check-label" for="kind-freelancer">Freelancer</label>
                    </div>
                </fieldset>
                <div class="mb-3">
                    <label for="access_expires_at" class="form-label fw-bold">Freelancer access ends on</label>
                    <input id="access_expires_at" name="access_expires_at" type="date" value="{{ old('access_expires_at', $defaultExpiry) }}" class="form-control @error('access_expires_at') is-invalid @enderror">
                    <div class="form-text">Only used for freelancers. Their access stops automatically at the end of this day (up to one year ahead).</div>
                    @error('access_expires_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <button type="submit" class="btn btn-primary">Invite</button>
            </form>
        </div>
    </div>
@endsection
