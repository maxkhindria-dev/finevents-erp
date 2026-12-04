<?php

use App\Http\Controllers\Auth\BreakGlassController;
use App\Http\Controllers\Auth\GoogleSignInController;
use App\Http\Controllers\Auth\PasskeyController;
use App\Http\Controllers\Auth\SignOutController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Crm\ContactController;
use App\Http\Controllers\Crm\DealController;
use App\Http\Controllers\People\PeopleController;
use App\Http\Controllers\People\PersonAccessController;
use App\Http\Controllers\Security\AccessReviewController;
use App\Http\Controllers\Security\AuditLogController;
use App\Http\Controllers\Work\ClientController;
use App\Http\Controllers\Work\OrganisationController;
use App\Http\Controllers\Work\ProjectController;
use Illuminate\Support\Facades\Route;

/*
| Three tiers of routes (a test enforces this):
|  1. Public: the sign-in page, the Google round trip, and the break-glass page.
|  2. Signed in: the second-factor screens (authenticator/passkey setup and
|     check, used before sensitive actions) and sign-out.
|  3. Everything else: signed in + a "can:" permission check. Sensitive actions
|     also need a recent second-factor check ("mfa.fresh"), always listed AFTER
|     the permission check, so people who may not act are never asked for one.
|
| Everyday sign-in is Google only: Google Workspace enforces 2-Step
| Verification (decided 1 Dec 2026, CLAUDE.md §5.1).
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

// 2. Signed in: second-factor screens (before sensitive actions) and sign-out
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
Route::middleware('auth')->group(function () {
    Route::view('/home', 'home')->middleware('can:use-app')->name('home');

    // People admin (Admins and above; each action re-checked by the policies).
    Route::get('/people', [PeopleController::class, 'index'])->middleware('can:viewAny,App\\Models\\Person')->name('people.index');
    Route::get('/people/invite', [PeopleController::class, 'create'])->middleware('can:viewAny,App\\Models\\Person')->name('people.invite');
    Route::post('/people', [PeopleController::class, 'store'])->middleware('can:viewAny,App\\Models\\Person')->name('people.store');
    Route::get('/people/{person}', [PeopleController::class, 'show'])->middleware('can:view,person')->name('people.show');
    Route::put('/people/{person}', [PeopleController::class, 'update'])->middleware('can:update,person')->name('people.update');

    // Core records. Lists show only what the viewer may see; every action is re-checked.
    Route::get('/organisation', [OrganisationController::class, 'index'])->middleware('can:viewAny,App\\Models\\Entity')->name('organisation');
    Route::put('/entities/{entity}', [OrganisationController::class, 'updateEntity'])->middleware('can:update,entity')->name('entities.update');
    Route::post('/teams', [OrganisationController::class, 'storeTeam'])->middleware('can:viewAny,App\\Models\\Team')->name('teams.store');
    Route::put('/teams/{team}', [OrganisationController::class, 'updateTeam'])->middleware('can:update,team')->name('teams.update');

    Route::get('/clients', [ClientController::class, 'index'])->middleware('can:viewAny,App\\Models\\Client')->name('clients.index');
    Route::get('/clients/new', [ClientController::class, 'create'])->middleware('can:viewAny,App\\Models\\Client')->name('clients.create');
    Route::post('/clients', [ClientController::class, 'store'])->middleware('can:viewAny,App\\Models\\Client')->name('clients.store');
    Route::get('/clients/{client}', [ClientController::class, 'show'])->middleware('can:view,client')->name('clients.show');
    Route::get('/clients/{client}/edit', [ClientController::class, 'edit'])->middleware('can:update,client')->name('clients.edit');
    Route::put('/clients/{client}', [ClientController::class, 'update'])->middleware('can:update,client')->name('clients.update');
    Route::put('/clients/{client}/members', [ClientController::class, 'setMembers'])->middleware('can:update,client')->name('clients.members');
    Route::put('/clients/{client}/owners', [ClientController::class, 'setOwners'])->middleware('can:update,client')->name('clients.owners');

    // CRM (Phase 2). Lists show only what the viewer may see; creating needs the client to be visible and the viewer to be an employee.
    Route::get('/contacts', [ContactController::class, 'index'])->middleware('can:viewAny,App\\Models\\Contact')->name('contacts.index');
    Route::get('/contacts/new', [ContactController::class, 'create'])->middleware('can:viewAny,App\\Models\\Contact')->name('contacts.create');
    Route::post('/contacts', [ContactController::class, 'store'])->middleware('can:viewAny,App\\Models\\Contact')->name('contacts.store');
    Route::get('/contacts/{contact}', [ContactController::class, 'show'])->middleware('can:view,contact')->name('contacts.show');
    Route::get('/contacts/{contact}/edit', [ContactController::class, 'edit'])->middleware('can:update,contact')->name('contacts.edit');
    Route::put('/contacts/{contact}', [ContactController::class, 'update'])->middleware('can:update,contact')->name('contacts.update');

    Route::get('/deals', [DealController::class, 'index'])->middleware('can:viewAny,App\\Models\\Deal')->name('deals.index');
    Route::get('/deals/new', [DealController::class, 'create'])->middleware('can:viewAny,App\\Models\\Deal')->name('deals.create');
    Route::post('/deals', [DealController::class, 'store'])->middleware('can:viewAny,App\\Models\\Deal')->name('deals.store');
    Route::get('/deals/{deal}', [DealController::class, 'show'])->middleware('can:view,deal')->name('deals.show');
    Route::get('/deals/{deal}/edit', [DealController::class, 'edit'])->middleware('can:update,deal')->name('deals.edit');
    Route::put('/deals/{deal}', [DealController::class, 'update'])->middleware('can:update,deal')->name('deals.update');

    Route::get('/projects', [ProjectController::class, 'index'])->middleware('can:viewAny,App\\Models\\Project')->name('projects.index');
    Route::get('/projects/new', [ProjectController::class, 'create'])->middleware('can:viewAny,App\\Models\\Project')->name('projects.create');
    Route::post('/projects', [ProjectController::class, 'store'])->middleware('can:viewAny,App\\Models\\Project')->name('projects.store');
    Route::get('/projects/{project}', [ProjectController::class, 'show'])->middleware('can:view,project')->name('projects.show');
    Route::get('/projects/{project}/edit', [ProjectController::class, 'edit'])->middleware('can:update,project')->name('projects.edit');
    Route::put('/projects/{project}', [ProjectController::class, 'update'])->middleware('can:update,project')->name('projects.update');
    Route::put('/projects/{project}/members', [ProjectController::class, 'setMembers'])->middleware('can:manageMembers,project')->name('projects.members');
    Route::put('/projects/{project}/budget', [ProjectController::class, 'setBudget'])->middleware('can:update,project')->name('projects.budget');

    // Audit log (Owner and Super Admins; exporting is Owner only) and the quarterly access review.
    Route::get('/audit-log', [AuditLogController::class, 'index'])->middleware('can:viewAny,App\\Models\\AuditEvent')->name('audit-log.index');
    Route::get('/audit-log/export', [AuditLogController::class, 'export'])->middleware(['can:export,App\\Models\\AuditEvent', 'mfa.fresh'])->name('audit-log.export');
    Route::get('/access-review', [AccessReviewController::class, 'index'])->middleware('can:viewAny,App\\Models\\AccessReview')->name('access-review.index');
    Route::post('/access-review', [AccessReviewController::class, 'store'])->middleware(['can:create,App\\Models\\AccessReview', 'mfa.fresh'])->name('access-review.store');
    Route::get('/access-review/{review}', [AccessReviewController::class, 'show'])->middleware('can:view,review')->name('access-review.show');

    // Sensitive actions: permission check first, then a recent second-factor
    // check; each is audited and emailed to the Owner.
    Route::put('/people/{person}/role', [PersonAccessController::class, 'changeRole'])->middleware(['can:update,person', 'mfa.fresh'])->name('people.role');
    Route::put('/people/{person}/entities', [PersonAccessController::class, 'setEntities'])->middleware(['can:changeEntityScope,person', 'mfa.fresh'])->name('people.entities');
    Route::post('/people/{person}/grants', [PersonAccessController::class, 'grant'])->middleware(['can:grantSensitive,person', 'mfa.fresh'])->name('people.grants.store');
    Route::delete('/people/{person}/grants/{grant}', [PersonAccessController::class, 'revoke'])->middleware(['can:grantSensitive,person', 'mfa.fresh'])->name('people.grants.destroy');
    Route::post('/people/{person}/offboard', [PersonAccessController::class, 'offboard'])->middleware(['can:offboard,person', 'mfa.fresh'])->name('people.offboard');
    Route::post('/people/{person}/reset-second-factor', [PersonAccessController::class, 'resetSecondFactor'])->middleware(['can:resetSecondFactor,person', 'mfa.fresh'])->name('people.reset-second-factor');
});
