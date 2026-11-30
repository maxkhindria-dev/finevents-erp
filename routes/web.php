<?php

use App\Http\Controllers\Auth\BreakGlassController;
use App\Http\Controllers\Auth\GoogleSignInController;
use App\Http\Controllers\Auth\PasskeyController;
use App\Http\Controllers\Auth\SignOutController;
use App\Http\Controllers\Auth\TwoFactorController;
use Illuminate\Support\Facades\Route;

/*
| Three tiers of routes (a test enforces this):
|  1. Public: the sign-in page, the Google round trip, and the break-glass page.
|  2. Signed in, second factor pending: authenticator/passkey setup and
|     challenge, and sign-out.
|  3. Everything else: signed in + second factor + a "can:" permission check.
*/

// 1. Public
Route::get('/', function () {
    return auth()->check() ? redirect()->route('home') : view('auth.sign-in');
})->name('login');

Route::middleware('throttle:sign-in')->group(function () {
    Route::get('/auth/google', [GoogleSignInController::class, 'redirect'])->name('auth.google');
    Route::get('/auth/google/callback', [GoogleSignInController::class, 'callback'])->name('auth.google.callback');
});

// Sealed emergency access: 3 attempts an hour, every attempt emailed to the Owner.
Route::middleware('guest')->group(function () {
    Route::get('/break-glass', [BreakGlassController::class, 'show'])->name('break-glass');
    Route::post('/break-glass', [BreakGlassController::class, 'attempt'])->middleware('throttle:break-glass');
});

// 2. Signed in, second factor pending
Route::middleware('auth')->group(function () {
    Route::get('/mfa/setup', [TwoFactorController::class, 'showSetup'])->name('mfa.setup');
    Route::post('/mfa/setup', [TwoFactorController::class, 'confirmSetup'])->middleware('throttle:mfa');
    Route::get('/mfa', [TwoFactorController::class, 'showChallenge'])->name('mfa.challenge');
    Route::post('/mfa', [TwoFactorController::class, 'verify'])->middleware('throttle:mfa');
    Route::post('/sign-out', SignOutController::class)->name('sign-out');

    // Passkeys / security keys (Owner and Super Admins).
    Route::get('/passkeys/setup', [PasskeyController::class, 'showSetup'])->name('passkeys.setup');
    Route::post('/passkeys/register/options', [PasskeyController::class, 'registrationOptions'])->middleware('throttle:sign-in');
    Route::post('/passkeys/register', [PasskeyController::class, 'register'])->middleware('throttle:mfa');
    Route::get('/passkeys/challenge', [PasskeyController::class, 'showChallenge'])->name('passkeys.challenge');
    Route::post('/passkeys/authenticate/options', [PasskeyController::class, 'authenticationOptions'])->middleware('throttle:sign-in');
    Route::post('/passkeys/authenticate', [PasskeyController::class, 'authenticate'])->middleware('throttle:mfa');
});

// 3. The app
Route::middleware(['auth', 'mfa'])->group(function () {
    Route::view('/home', 'home')->middleware('can:use-app')->name('home');
});
