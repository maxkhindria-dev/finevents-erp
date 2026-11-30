@extends('layouts.app')

@section('title', 'Organisation')

@section('content')
    <h1 class="h3 mb-3">Organisation</h1>
    <div class="row g-4">
        @foreach ($entities as $entity)
            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-body">
                        <h2 class="h5">{{ $entity->name }} <span class="badge text-bg-light">{{ $entity->code }}</span></h2>
                        @can('update', $entity)
                            <form method="POST" action="{{ route('entities.update', $entity) }}" class="mb-3">
                                @csrf @method('PUT')
                                <label class="form-label small" for="name-{{ $entity->id }}">Name</label>
                                <input id="name-{{ $entity->id }}" name="name" value="{{ $entity->name }}" class="form-control form-control-sm mb-2" required maxlength="120">
                                <div class="row g-2">
                                    <div class="col-6">
                                        <label class="form-label small" for="cur-{{ $entity->id }}">Currency</label>
                                        <select id="cur-{{ $entity->id }}" name="currency" class="form-select form-select-sm">
                                            @foreach (['EUR', 'GBP', 'USD'] as $c)<option @selected($entity->currency === $c)>{{ $c }}</option>@endforeach
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small" for="acc-{{ $entity->id }}">Accounting</label>
                                        <select id="acc-{{ $entity->id }}" name="accounting_system" class="form-select form-select-sm">
                                            @foreach (['pennylane' => 'Pennylane', 'xero' => 'Xero'] as $v => $l)<option value="{{ $v }}" @selected($entity->accounting_system === $v)>{{ $l }}</option>@endforeach
                                        </select>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-sm btn-primary mt-2">Save</button>
                            </form>
                        @else
                            <p class="small text-muted">{{ $entity->currency }} · {{ ucfirst($entity->accounting_system) }}</p>
                        @endcan

                        <h3 class="h6">Teams</h3>
                        <ul class="list-unstyled">
                            @forelse ($teams[$entity->id] ?? [] as $team)
                                <li class="mb-1">
                                    @can('update', $team)
                                        <form method="POST" action="{{ route('teams.update', $team) }}" class="d-flex gap-1">
                                            @csrf @method('PUT')
                                            <label class="visually-hidden" for="team-{{ $team->id }}">Team name</label>
                                            <input id="team-{{ $team->id }}" name="name" value="{{ $team->name }}" class="form-control form-control-sm" required maxlength="80">
                                            <button type="submit" class="btn btn-sm btn-outline-primary">Rename</button>
                                        </form>
                                    @else
                                        {{ $team->name }}
                                    @endcan
                                </li>
                            @empty
                                <li class="text-muted small">No teams yet.</li>
                            @endforelse
                        </ul>
                        @can('create', [\App\Models\Team::class, $entity])
                            <form method="POST" action="{{ route('teams.store') }}" class="d-flex gap-1">
                                @csrf
                                <input type="hidden" name="entity_id" value="{{ $entity->id }}">
                                <label class="visually-hidden" for="new-team-{{ $entity->id }}">New team</label>
                                <input id="new-team-{{ $entity->id }}" name="name" placeholder="New team" class="form-control form-control-sm" required maxlength="80">
                                <button type="submit" class="btn btn-sm btn-secondary">Add</button>
                            </form>
                        @endcan
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
