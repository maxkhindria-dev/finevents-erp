@extends('layouts.app')

@section('title', 'Security keys')

@push('scripts')
    @vite('resources/js/passkeys.js')
@endpush

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            @if ($keys === [])
                <h1 class="h4 mb-3">Set up your passkey or security key</h1>
                <p>As Owner or Super Admin, you confirm sensitive actions (such as changing someone's access or exporting data) with a <strong>passkey</strong> (your phone, or your laptop's fingerprint or face sign-in) or a <strong>hardware security key</strong> such as a YubiKey. This is the strongest protection available, and it's what bank security reviews expect for administrator accounts.</p>
            @else
                <h1 class="h4 mb-3">Your security keys</h1>
                <ul class="list-group mb-3">
                    @foreach ($keys as $key)
                        <li class="list-group-item d-flex justify-content-between">
                            <span>{{ $key->name }}</span>
                            <span class="text-muted small">{{ $key->last_used_at ? 'last used '.$key->last_used_at->diffForHumans() : 'not used yet' }}</span>
                        </li>
                    @endforeach
                </ul>
                @if (count($keys) === 1)
                    <div class="alert alert-warning">Add a <strong>second key</strong> as a backup, so losing one doesn't lock you out.</div>
                @endif
            @endif

            <div class="card card-body">
                <label for="passkey-name" class="form-label fw-bold">Name this key</label>
                <input id="passkey-name" type="text" maxlength="80" class="form-control" placeholder="e.g. My iPhone, YubiKey (desk)">
                <button id="passkey-register" type="button" class="btn btn-primary mt-3">{{ $keys === [] ? 'Set up my key' : 'Add another key' }}</button>
                <div id="passkey-message" class="alert alert-danger mt-3 mb-0 d-none" role="alert"></div>
            </div>

            @if ($keys !== [])
                <a href="{{ route('home') }}" class="btn btn-link mt-3 ps-0">Continue to FinEvents ERP</a>
            @endif
        </div>
    </div>
@endsection
