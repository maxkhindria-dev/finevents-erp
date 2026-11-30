<?php

/*
| Owner alerts (CLAUDE.md §5.5): new country, repeated failed access.
*/

use App\Mail\SecurityAlert;
use App\Models\Person;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

require_once __DIR__.'/../Auth/AuthHelpers.php';

beforeEach(function () {
    config(['finevents.workspace_domain' => TEST_DOMAIN, 'finevents.geo.trust_country_header' => true]);
    $this->withoutVite();
    Mail::fake();
    Person::factory()->owner()->in(franceEntity())->create(['email' => 'owner@'.TEST_DOMAIN]);
});

function signInFrom(Person $person, string $country, TestCase $test): void
{
    googleReturns($person->email, 'google-'.$person->id);
    $test->withHeader('CF-IPCountry', $country)->get('/auth/google/callback');
    $test->post('/sign-out');
}

it('alerts the Owner when someone signs in from a country never seen for their account', function () {
    $person = invitedPerson();

    signInFrom($person, 'FR', $this);
    signInFrom($person, 'FR', $this);
    Mail::assertNothingSent();             // first country, then the same one: quiet

    signInFrom($person, 'RU', $this);
    Mail::assertSent(SecurityAlert::class, fn (SecurityAlert $m) => $m->alertSubject === 'Sign-in from a new country'
        && str_contains($m->summary, 'RU') && $m->hasTo('owner@'.TEST_DOMAIN));
    expect(DB::table('audit_events')->where('action', 'auth.signed_in')->where('country', 'RU')->exists())->toBeTrue();
});

it('ignores the country header unless this environment is set to trust it', function () {
    config(['finevents.geo.trust_country_header' => false]);
    $person = invitedPerson();

    signInFrom($person, 'FR', $this);
    signInFrom($person, 'RU', $this);

    Mail::assertNothingSent();
    expect(DB::table('person_countries')->count())->toBe(0);
});

it('alerts once when someone keeps entering wrong codes', function () {
    $person = invitedPerson();
    signInFully($person, $this);
    session()->forget('mfa_verified_at');
    $this->travel(2)->minutes();             // fresh rate-limit window

    foreach (range(1, 5) as $i) {
        $this->post('/mfa', ['code' => '000000']);
    }
    Mail::assertSent(SecurityAlert::class, fn (SecurityAlert $m) => $m->alertSubject === 'Repeated failed two-step verification');

    $this->travel(2)->minutes();
    $this->post('/mfa', ['code' => '000000']);  // 6th: no second alert for the same burst
    Mail::assertSent(SecurityAlert::class, 1);
});

it('alerts when one address keeps getting refused at sign-in', function () {
    config(['finevents.alert_thresholds.sign_in_refusals.count' => 3]);
    googleReturns('stranger@gmail.com', 'google-x', ['hd' => null]);

    foreach (range(1, 3) as $i) {
        $this->get('/auth/google/callback');
    }

    Mail::assertSent(SecurityAlert::class, fn (SecurityAlert $m) => $m->alertSubject === 'Repeated refused sign-ins');
});
