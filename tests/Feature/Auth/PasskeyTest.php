<?php

/*
| Passkeys / hardware keys (CLAUDE.md §5.1): required for the Owner and
| Super Admins. These tests use a software authenticator with a real key pair,
| so the full cryptographic verification runs.
*/

use App\Access\AccessContext;
use App\Auth\TwoFactor;
use App\Enums\Role;
use App\Models\Passkey;
use App\Models\Person;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use Tests\Support\SoftwareAuthenticator;
use Tests\TestCase;

require_once __DIR__.'/AuthHelpers.php';

beforeEach(function () {
    config([
        'finevents.workspace_domain' => TEST_DOMAIN,
        'finevents.passkeys.rp_id' => 'localhost',
        'finevents.passkeys.origin' => 'http://localhost',
    ]);
    $this->withoutVite();
});

function signInWithGoogle(Person $person, TestCase $test): void
{
    googleReturns($person->email, $person->google_id ?? 'google-'.$person->id);
    $test->get('/auth/google/callback');
}

/** @param  array<string, mixed>  $tweaks */
function registerKey(TestCase $test, SoftwareAuthenticator $key, array $tweaks = []): TestResponse
{
    $options = (string) $test->postJson('/passkeys/register/options')->getContent();

    return $test->postJson('/passkeys/register', ['credential' => $key->register($options, $tweaks), 'name' => 'Test key']);
}

/** @param  array<string, mixed>  $tweaks */
function useKey(TestCase $test, SoftwareAuthenticator $key, array $tweaks = []): TestResponse
{
    $options = (string) $test->postJson('/passkeys/authenticate/options')->getContent();

    return $test->postJson('/passkeys/authenticate', ['credential' => $key->sign($options, $tweaks)]);
}

function leader(string $role = 'owner', array $attributes = []): Person
{
    return Person::factory()->role(Role::from($role))->in(franceEntity())->create(['email' => $role.'@'.TEST_DOMAIN] + $attributes);
}

it('sends the Owner and Super Admins to passkey setup (not the authenticator app) at their first sensitive action', function (string $role) {
    signInWithGoogle(leader($role), $this);

    $this->get('/home')->assertOk();
    $this->get(sensitiveRoute())->assertRedirect(route('passkeys.setup'));
    $this->get('/mfa/setup')->assertRedirect(route('passkeys.setup'));
    $this->get('/passkeys/setup')->assertOk()->assertSee('Set up my key');
})->with(['owner', 'super_admin']);

it('registers a first key, which opens the app', function () {
    $owner = leader();
    signInWithGoogle($owner, $this);

    registerKey($this, new SoftwareAuthenticator)->assertOk()->assertJson(['ok' => true]);

    $this->get('/home')->assertOk();
    $stored = DB::table('passkeys')->where('person_id', $owner->id)->first();
    expect($stored)->not->toBeNull()
        ->and($stored->name)->toBe('Test key')
        ->and(DB::table('audit_events')->where('action', 'auth.passkey_registered')->exists())->toBeTrue();
});

it('after a new sign-in, asks for the key only before sensitive actions, and accepts it', function () {
    $owner = leader();
    $key = new SoftwareAuthenticator;
    signInWithGoogle($owner, $this);
    registerKey($this, $key);
    $this->post('/sign-out');

    signInWithGoogle($owner, $this);
    $this->get('/home')->assertOk();
    $this->get(sensitiveRoute())->assertRedirect(route('passkeys.challenge'));

    useKey($this, $key)->assertOk()->assertJson(['ok' => true, 'redirect' => url('/_test/sensitive')]);
    $this->get('/_test/sensitive')->assertOk();
});

it('refuses forged or misused key responses', function (array $tweaks) {
    $owner = leader();
    $key = new SoftwareAuthenticator;
    signInWithGoogle($owner, $this);
    registerKey($this, $key);
    session()->forget('mfa_verified_at');
    useKey($this, $key)->assertOk();          // a genuine use first (counter 1)
    session()->forget('mfa_verified_at');

    useKey($this, $key, $tweaks)->assertStatus(422);
    $this->get(sensitiveRoute())->assertRedirect(route('passkeys.challenge'));
})->with([
    'signed for a look-alike website' => [['origin' => 'https://finevents-login.example']],
    'no PIN, fingerprint or face check' => [['uv' => false]],
    'replayed old signature counter (cloned key)' => [['counter' => 1]],
    'challenge we never issued' => [['challenge' => SoftwareAuthenticator::b64u(random_bytes(32))]],
]);

it('refuses a key registered with no PIN or for another website', function (array $tweaks) {
    signInWithGoogle(leader(), $this);

    registerKey($this, new SoftwareAuthenticator, $tweaks)->assertStatus(422);
    expect(DB::table('passkeys')->count())->toBe(0);
})->with([
    'no user verification' => [['uv' => false]],
    'another website' => [['origin' => 'https://evil.example']],
]);

it('refuses someone else\'s key', function () {
    $owner = leader();
    $superAdmin = leader('super_admin');
    $theirKey = new SoftwareAuthenticator;

    signInWithGoogle($superAdmin, $this);
    registerKey($this, $theirKey);
    $this->post('/sign-out');

    signInWithGoogle($owner, $this);
    registerKey($this, new SoftwareAuthenticator);
    session()->forget('mfa_verified_at');

    useKey($this, $theirKey)->assertStatus(422);
});

it('uses each challenge only once', function () {
    $owner = leader();
    $key = new SoftwareAuthenticator;
    signInWithGoogle($owner, $this);
    registerKey($this, $key);
    session()->forget('mfa_verified_at');

    $options = (string) $this->postJson('/passkeys/authenticate/options')->getContent();
    $this->postJson('/passkeys/authenticate', ['credential' => $key->sign($options)])->assertOk();
    session()->forget('mfa_verified_at');

    // Same challenge again, freshly signed: refused.
    $this->postJson('/passkeys/authenticate', ['credential' => $key->sign($options)])->assertStatus(422);
});

it('refuses authenticator-app codes from the Owner and Super Admins, even correct ones', function () {
    $superAdmin = leader('super_admin');
    $secret = app(TwoFactor::class)->newSecret();
    app(TwoFactor::class)->enrolSealed($superAdmin, $secret); // e.g. set up before promotion
    signInWithGoogle($superAdmin, $this);

    $this->post('/mfa', ['code' => currentCode($secret)])->assertRedirect(route('passkeys.setup'));
    $this->get(sensitiveRoute())->assertRedirect(route('passkeys.setup'));
});

it('keeps passkey screens for the Owner and Super Admins only', function () {
    signInWithGoogle(invitedPerson(), $this);

    $this->get('/passkeys/setup')->assertForbidden();
    $this->postJson('/passkeys/register/options')->assertForbidden();
});

it('needs a fresh key check before adding another key', function () {
    $owner = leader();
    $key = new SoftwareAuthenticator;
    signInWithGoogle($owner, $this);
    registerKey($this, $key);

    $this->travel(11)->minutes();
    $this->get('/passkeys/setup')->assertRedirect(route('passkeys.challenge'));
    $this->postJson('/passkeys/register', ['credential' => '{}'])->assertForbidden();

    useKey($this, $key)->assertOk();
    registerKey($this, new SoftwareAuthenticator)->assertOk();
    expect(DB::table('passkeys')->where('person_id', $owner->id)->count())->toBe(2);
});

it('asks leadership for their key before sensitive actions after 10 minutes', function () {
    sensitiveRoute();
    $owner = leader();
    $key = new SoftwareAuthenticator;
    signInWithGoogle($owner, $this);
    registerKey($this, $key);

    $this->travel(11)->minutes();
    $this->get('/_test/sensitive')->assertRedirect(route('passkeys.challenge'));
    useKey($this, $key)->assertOk()->assertJson(['redirect' => url('/_test/sensitive')]);
});

it('lets people see only their own keys, and never remove their last one', function () {
    $owner = leader();
    signInWithGoogle($owner, $this);
    registerKey($this, new SoftwareAuthenticator);
    $key = app(AccessContext::class)->runAsSystem(fn () => Passkey::query()->firstOrFail());
    $superAdmin = leader('super_admin');

    expect(app(AccessContext::class)->runAs($superAdmin, fn () => Passkey::query()->count()))->toBe(0)
        ->and(Gate::forUser($superAdmin)->allows('view', $key))->toBeFalse()
        ->and(Gate::forUser($owner->fresh())->allows('delete', $key))->toBeFalse();
});

it('throttles key guessing to 5 checks a minute', function () {
    $owner = leader();
    $key = new SoftwareAuthenticator;
    signInWithGoogle($owner, $this);
    registerKey($this, $key);
    session()->forget('mfa_verified_at');

    // Registering was check 1 this minute.
    foreach (range(2, 4) as $i) {
        useKey($this, $key, ['uv' => false]);
    }

    useKey($this, $key, ['uv' => false])->assertStatus(422);  // check 5: still allowed
    useKey($this, $key)->assertStatus(429);                    // check 6: refused, even a genuine one
});
