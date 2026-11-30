@extends('layouts.app')

@section('title', 'Emergency access')

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-5">
            <form method="POST" action="{{ route('break-glass') }}" class="card card-body mt-4 border-danger">
                @csrf
                <h1 class="h4 mb-2">Emergency access</h1>
                <p class="small text-muted">For use only with the sealed break-glass envelope. Every attempt is emailed to the Owner and recorded. Three attempts per hour.</p>

                <label for="passphrase" class="form-label fw-bold">Passphrase</label>
                <input id="passphrase" name="passphrase" type="password" autocomplete="off" required
                       class="form-control @error('passphrase') is-invalid @enderror">
                @error('passphrase')<div class="invalid-feedback">{{ $message }}</div>@enderror

                <label for="code" class="form-label fw-bold mt-3">6-digit code</label>
                <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" required class="form-control">

                <button type="submit" class="btn btn-danger mt-3">Sign in with break-glass account</button>
            </form>
        </div>
    </div>
@endsection
