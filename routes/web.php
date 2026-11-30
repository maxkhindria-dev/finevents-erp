<?php

use App\Http\Controllers\Auth\BreakGlassController;
use App\Http\Controllers\Auth\GoogleSignInController;
use App\Http\Controllers\Auth\PasskeyController;
use App\Http\Controllers\Auth\SignOutController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\People\PeopleController;
use App\Http\Controllers\People\PersonAccessController;
use App\Http\Controllers\Security\AccessReviewController;
use App\Http\Controllers\Security\AuditLogController;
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

    // People admin (Admins and above; each action re-checked by the policies).
    Route::get('/people', [PeopleController::class, 'index'])->middleware('can:viewAny,App\\Models\\Person')->name('people.index');
    Route::get('/people/invite', [PeopleController::class, 'create'])->middleware('can:viewAny,App\\Models\\Person')->name('people.invite');
    Route::post('/people', [PeopleController::class, 'store'])->middleware('can:viewAny,App\\Models\\Person')->name('people.store');
    Route::get('/people/{person}', [PeopleController::class, 'show'])->middleware('can:view,person')->name('people.show');
    Route::put('/people/{person}', [PeopleController::class, 'update'])->middleware('can:update,person')->name('people.update');

    // Audit log (Owner and Super Admins; exporting is Owner only) and the quarterly access review.
    Route::get('/audit-log', [AuditLogController::class, 'index'])->middleware('can:viewAny,App\\Models\\AuditEvent')->name('audit-log.index');
    Route::get('/audit-log/export', [AuditLogController::class, 'export'])->middleware(['can:export,App\\Models\\AuditEvent', 'mfa.fresh'])->name('audit-log.export');
    Route::get('/access-review', [AccessReviewController::class, 'index'])->middleware('can:viewAny,App\\Models\\AccessReview')->name('access-review.index');
    Route::post('/access-review', [AccessReviewController::class, 'store'])->middleware(['can:create,App\\Models\\AccessReview', 'mfa.fresh'])->name('access-review.store');
    Route::get('/access-review/{review}', [AccessReviewController::class, 'show'])->middleware('can:view,review')->name('access-review.show');

    // Sensitive actions: a recent second-factor check, an audit entry and an email to the Owner.
    Route::middleware('mfa.fresh')->group(function () {
        Route::put('/people/{person}/role', [PersonAccessController::class, 'changeRole'])->middleware('can:view,person')->name('people.role');
        Route::put('/people/{person}/entities', [PersonAccessController::class, 'setEntities'])->middleware('can:changeEntityScope,person')->name('people.entities');
        Route::post('/people/{person}/grants', [PersonAccessController::class, 'grant'])->middleware('can:grantSensitive,person')->name('people.grants.store');
        Route::delete('/people/{person}/grants/{grant}', [PersonAccessController::class, 'revoke'])->middleware('can:grantSensitive,person')->name('people.grants.destroy');
        Route::post('/people/{person}/offboard', [PersonAccessController::class, 'offboard'])->middleware('can:offboard,person')->name('people.offboard');
        Route::post('/people/{person}/reset-second-factor', [PersonAccessController::class, 'resetSecondFactor'])->middleware('can:resetSecondFactor,person')->name('people.reset-second-factor');
    });
});
