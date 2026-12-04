@extends('layouts.app')

@section('title', $deal->exists ? 'Edit deal' : 'Add a deal')

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <h1 class="h3 mb-3">{{ $deal->exists ? 'Edit '.$deal->title : 'Add a deal' }}</h1>
            <form method="POST" action="{{ $deal->exists ? route('deals.update', $deal) : route('deals.store') }}" class="card card-body">
                @csrf
                @if ($deal->exists) @method('PUT') @endif
                @unless ($deal->exists)
                    <label for="client_id" class="form-label fw-bold">Company</label>
                    <select id="client_id" name="client_id" class="form-select mb-3" required>
                        @foreach ($clients as $client)<option value="{{ $client->id }}" @selected(old('client_id', $selectedClient) == $client->id)>{{ $client->name }}</option>@endforeach
                    </select>
                @endunless
                <label for="title" class="form-label fw-bold">Deal</label>
                <input id="title" name="title" value="{{ old('title', $deal->title) }}" required maxlength="160" class="form-control mb-3 @error('title') is-invalid @enderror" placeholder="e.g. Investor Day 2027">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label for="deal_stage_id" class="form-label fw-bold">Stage</label>
                        <select id="deal_stage_id" name="deal_stage_id" class="form-select" required>
                            @foreach ($stages as $stage)<option value="{{ $stage->id }}" @selected(old('deal_stage_id', $deal->deal_stage_id) == $stage->id)>{{ $stage->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="expected_on" class="form-label fw-bold">Expected date</label>
                        <input id="expected_on" name="expected_on" type="date" value="{{ old('expected_on', $deal->expected_on?->toDateString()) }}" class="form-control">
                    </div>
                </div>
                @if ($deal->exists)
                    <label for="owner_person_id" class="form-label fw-bold">Owner</label>
                    <select id="owner_person_id" name="owner_person_id" class="form-select mb-3">
                        @foreach ($people as $person)<option value="{{ $person->id }}" @selected(old('owner_person_id', $deal->owner_person_id) == $person->id)>{{ $person->full_name }}</option>@endforeach
                    </select>
                @endif
                <div class="row g-3 mb-3">
                    <div class="col-md-8">
                        <label for="next_step" class="form-label fw-bold">Next step</label>
                        <input id="next_step" name="next_step" value="{{ old('next_step', $deal->next_step) }}" maxlength="190" class="form-control" placeholder="e.g. Send proposal">
                    </div>
                    <div class="col-md-4">
                        <label for="next_step_on" class="form-label fw-bold">By</label>
                        <input id="next_step_on" name="next_step_on" type="date" value="{{ old('next_step_on', $deal->next_step_on?->toDateString()) }}" class="form-control">
                    </div>
                </div>
                @if ($projects->isNotEmpty())
                    <label for="project_id" class="form-label fw-bold">Event (project)</label>
                    <select id="project_id" name="project_id" class="form-select mb-3">
                        <option value="">Not linked yet</option>
                        @foreach ($projects as $project)<option value="{{ $project->id }}" @selected(old('project_id', $deal->project_id) == $project->id)>{{ $project->code }} · {{ $project->name }}</option>@endforeach
                    </select>
                @endif
                @if ($canEditMoney)
                    <fieldset class="border rounded p-3 mb-3">
                        <legend class="h6 float-none w-auto px-1 mb-0">Value and margin <span class="badge text-bg-light border">Restricted</span></legend>
                        <p class="small text-muted">Visible to FinEvents employees, never to freelancers.</p>
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label for="value" class="form-label fw-bold">Value</label>
                                <input id="value" name="value" inputmode="decimal" value="{{ old('value', $financial?->value) }}" class="form-control @error('value') is-invalid @enderror">
                            </div>
                            <div class="col-md-3">
                                <label for="currency" class="form-label fw-bold">Currency</label>
                                <select id="currency" name="currency" class="form-select">
                                    @foreach ($currencies as $currency)<option @selected(old('currency', $financial?->currency ?? 'EUR') === $currency)>{{ $currency }}</option>@endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label for="probability" class="form-label fw-bold">Chance %</label>
                                <input id="probability" name="probability" inputmode="numeric" value="{{ old('probability', $financial?->probability) }}" class="form-control @error('probability') is-invalid @enderror">
                            </div>
                            <div class="col-md-2">
                                <label for="expected_margin" class="form-label fw-bold">Margin %</label>
                                <input id="expected_margin" name="expected_margin" inputmode="decimal" value="{{ old('expected_margin', $financial?->expected_margin) }}" class="form-control @error('expected_margin') is-invalid @enderror">
                            </div>
                        </div>
                    </fieldset>
                @endif
                @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
                <button type="submit" class="btn btn-primary">Save</button>
            </form>
        </div>
    </div>
@endsection
