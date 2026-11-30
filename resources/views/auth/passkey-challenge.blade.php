@extends('layouts.app')

@section('title', 'Use your security key')

@push('scripts')
    @vite('resources/js/passkeys.js')
@endpush

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-5">
            <div class="card card-body mt-4 text-center">
                <h1 class="h4 mb-3">Confirm it's you</h1>
                <p>Use your passkey or security key.</p>
                <button id="passkey-use" type="button" class="btn btn-primary btn-lg">Use my key</button>
                <div id="passkey-message" class="alert alert-danger mt-3 mb-0 d-none" role="alert"></div>
            </div>
        </div>
    </div>
@endsection
