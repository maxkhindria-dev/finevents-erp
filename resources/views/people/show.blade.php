@extends('layouts.app')

@section('title', $person->full_name)

@section('content')
    <a href="{{ route('people.index') }}" class="small">&larr; All people</a>
    <div class="d-flex align-items-center gap-3 mt-2 mb-3 flex-wrap">
        <h1 class="h3 mb-0">{{ $person->full_name }}</h1>
        <span class="badge text-bg-primary">{{ $person->role->label() }}</span>
        @unless ($person->isActive())
            <span class="badge text-bg-danger">{{ $person->status === \App\Enums\PersonStatus::Active ? 'Access expired' : ucfirst($person->status->value) }}</span>
        @endunless
    </div>
    <p class="text-muted">{{ $person->email }} · {{ $person->primaryEntity?->name }} · last sign-in {{ $person->last_login_at?->diffForHumans() ?? 'never' }}</p>

    <div class="row g-4">
        <div class="col-lg-6">
            {{-- Details --}}
            <div class="card">
                <div class="card-body">
                    <h2 class="h5">Details</h2>
                    @can('update', $person)
                        <form method="POST" action="{{ route('people.update', $person) }}">
                            @csrf @method('PUT')
                            <label for="full_name" class="form-label">Full name</label>
                            <input id="full_name" name="full_name" value="{{ old('full_name', $person->full_name) }}" required maxlength="120" class="form-control mb-2">
                            <label for="team_id" class="form-label">Team</label>
                            <select id="team_id" name="team_id" class="form-select mb-2">
                                <option value="">No team</option>
                                @foreach ($teams as $team)
                                    <option value="{{ $team->id }}" @selected($person->team_id === $team->id)>{{ $team->name }}</option>
                                @endforeach
                            </select>
                            <label for="kind" class="form-label">Type</label>
                            <select id="kind" name="kind" class="form-select mb-2">
                                <option value="employee" @selected($person->kind === \App\Enums\PersonKind::Employee)>Employee</option>
                                <option value="freelancer" @selected($person->kind === \App\Enums\PersonKind::Freelancer)>Freelancer</option>
                            </select>
                            <label for="access_expires_at" class="form-label">Freelancer access ends on</label>
                            <input id="access_expires_at" name="access_expires_at" type="date" value="{{ $person->access_expires_at?->toDateString() }}" class="form-control mb-3">
                            @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
                            <button type="submit" class="btn btn-primary">Save details</button>
                        </form>
                    @else
                        <dl class="mb-0">
                            <dt>Team</dt><dd>{{ $person->team?->name ?? '—' }}</dd>
                            <dt>Type</dt><dd>{{ ucfirst($person->kind->value) }}{{ $person->access_expires_at ? ' until '.$person->access_expires_at->toDateString() : '' }}</dd>
                        </dl>
                    @endcan
                </div>
            </div>

            {{-- Role --}}
            @if ($roles->count() > 1)
                <div class="card mt-4">
                    <div class="card-body">
                        <h2 class="h5">Role</h2>
                        <form method="POST" action="{{ route('people.role', $person) }}" class="d-flex gap-2">
                            @csrf @method('PUT')
                            <label for="role" class="visually-hidden">Role</label>
                            <select id="role" name="role" class="form-select">
                                @foreach ($roles as $role)
                                    <option value="{{ $role->value }}" @selected($person->role === $role)>{{ $role->label() }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-primary text-nowrap">Change role</button>
                        </form>
                        <p class="form-text mb-0">The Owner is emailed about every role change.</p>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-6">
            {{-- Entity access --}}
            @can('changeEntityScope', $person)
                <div class="card">
                    <div class="card-body">
                        <h2 class="h5">Extra entity access</h2>
                        <p class="small text-muted">Besides {{ $person->primaryEntity?->name }}, this person may also work in:</p>
                        <form method="POST" action="{{ route('people.entities', $person) }}">
                            @csrf @method('PUT')
                            @foreach ($entities->where('id', '!=', $person->primary_entity_id) as $entity)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="entities[]" value="{{ $entity->id }}" id="entity-{{ $entity->id }}"
                                        @checked($person->extraEntities->contains('id', $entity->id))>
                                    <label class="form-check-label" for="entity-{{ $entity->id }}">{{ $entity->name }}</label>
                                </div>
                            @endforeach
                            <button type="submit" class="btn btn-primary mt-2">Save entity access</button>
                        </form>
                    </div>
                </div>
            @endcan

            {{-- Sensitive permissions --}}
            @can('grantSensitive', $person)
                <div class="card mt-4">
                    <div class="card-body">
                        <h2 class="h5">Sensitive permissions</h2>
                        @forelse ($person->sensitiveGrants as $grant)
                            <form method="POST" action="{{ route('people.grants.destroy', [$person, $grant]) }}" class="d-flex justify-content-between align-items-center border-bottom py-2">
                                @csrf @method('DELETE')
                                <span>{{ ucfirst(\App\People\PeopleAdmin::fieldLabel($grant->field)) }} — {{ $entities->firstWhere('id', $grant->entity_id)?->name }}
                                    <span class="small text-muted">{{ $grant->expires_at ? 'until '.$grant->expires_at->toDateString() : 'no end date' }}</span></span>
                                <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                            </form>
                        @empty
                            <p class="text-muted small">None. This person can't see bank details, rates, salaries or deal values.</p>
                        @endforelse
                        <form method="POST" action="{{ route('people.grants.store', $person) }}" class="row g-2 mt-2">
                            @csrf
                            <div class="col-md-5">
                                <label for="field" class="visually-hidden">What</label>
                                <select id="field" name="field" class="form-select">
                                    @foreach ($fields as $field)
                                        <option value="{{ $field->value }}">{{ ucfirst(\App\People\PeopleAdmin::fieldLabel($field)) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="grant-entity" class="visually-hidden">Entity</label>
                                <select id="grant-entity" name="entity_id" class="form-select">
                                    @foreach ($entities as $entity)<option value="{{ $entity->id }}">{{ $entity->name }}</option>@endforeach
                                </select>
                            </div>
                            <div class="col-md-3"><button type="submit" class="btn btn-primary w-100">Grant</button></div>
                        </form>
                    </div>
                </div>
            @endcan

            {{-- Security actions --}}
            @if ($person->status !== \App\Enums\PersonStatus::Offboarded && (Gate::allows('resetSecondFactor', $person) || Gate::allows('offboard', $person)))
                <div class="card mt-4 border-danger">
                    <div class="card-body">
                        <h2 class="h5">Security</h2>
                        @can('resetSecondFactor', $person)
                            <form method="POST" action="{{ route('people.reset-second-factor', $person) }}" class="mb-3">
                                @csrf
                                <p class="small mb-2">Lost phone or key? Resetting signs them out and asks them to set up two-step verification again at their next sign-in.{{ $hasSecondFactor ? '' : ' (Not set up yet.)' }}</p>
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" name="confirm" value="1" id="confirm-reset" required>
                                    <label class="form-check-label small" for="confirm-reset">I've checked it's really them asking</label>
                                </div>
                                <button type="submit" class="btn btn-outline-danger">Reset two-step verification</button>
                            </form>
                        @endcan
                        @can('offboard', $person)
                            <form method="POST" action="{{ route('people.offboard', $person) }}">
                                @csrf
                                <p class="small mb-2"><strong>Offboarding</strong> blocks the account and ends all their sessions at once, and removes their keys, two-step setup and special permissions. Their past work and the audit history are kept.</p>
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" name="confirm" value="1" id="confirm-offboard" required>
                                    <label class="form-check-label small" for="confirm-offboard">I understand {{ $person->full_name }} loses access immediately</label>
                                </div>
                                <button type="submit" class="btn btn-danger">Offboard {{ $person->full_name }}</button>
                            </form>
                        @endcan
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
