<?php

/*
| The sealed break-glass account (CLAUDE.md §2 and §5.1).
*/

use App\Access\AccessContext;
use App\Auth\BreakGlass;
use App\Auth\GoogleSignIn;
use App\Auth\SignInRefused;
use App\Mail\SecurityAlert;
use App\Models\BreakGlassCredential;
use App\Models\Person;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Two\User;
use PragmaRX\Google2FA\Google2FA;

require_once __DIR__.'/AuthHelpers.php';

beforeEach(function () {
    config(['finevents.workspace_domain' => TEST_DOMAIN, 'finevents.security_alert_emails' => ['security@example.test']]);
    $this->withoutVite();
    Mail::fake();
    $this->owner = Person::factory()->owner()->in(franceEntity())->create(['email' => 'owner@'.TEST_DOMAIN]);
    $this->issued = app(BreakGlass::class)->issueCredentials(franceEntity());
});

function breakGlassCode(array $issued): string
{
    return app(Google2FA::class)->getCurrentOtp($issued['secret']);
}

it('signs in with the sealed passphrase and code, alerts the Owner, and shows a warning on every page', function () {
    $this->post('/break-glass', ['passphrase' => $this->issued['passphrase'], 'code' => breakGlassCode($this->issued)])
        ->assertRedirect(route('home'));

    $this->get('/home')->assertOk()->assertSee('Break-glass session');
    expect(DB::table('audit_events')->where('action', 'break_glass.signed_in')->exists())->toBeTrue();
    Mail::assertSent(SecurityAlert::class, fn (SecurityAlert $mail) => $mail->hasTo('owner@'.TEST_DOMAIN)
        && $mail->hasTo('security@example.test')
        && str_contains($mail->alertSubject, 'USED'));
});

it('accepts the passphrase typed in lower case and without dashes', function () {
    $typed = strtolower(str_replace('-', '', $this->issued['passphrase']));

    $this->post('/break-glass', ['passphrase' => $typed, 'code' => breakGlassCode($this->issued)])->assertRedirect(route('home'));
    $this->assertAuthenticated();
});

it('refuses wrong details, and still alerts and logs the attempt', function (string $what) {
    $passphrase = $what === 'passphrase' ? 'AAAAA-BBBBB-CCCCC-DDDDD-EEEEE-FFFFF' : $this->issued['passphrase'];
    $code = $what === 'code' ? '000000' : breakGlassCode($this->issued);

    $this->post('/break-glass', ['passphrase' => $passphrase, 'code' => $code])->assertSessionHasErrors('passphrase');

    $this->assertGuest();
    expect(DB::table('audit_events')->where('action', 'break_glass.sign_in_refused')->exists())->toBeTrue();
    Mail::assertSent(SecurityAlert::class, fn (SecurityAlert $mail) => str_contains($mail->alertSubject, 'Failed'));
})->with(['passphrase', 'code']);

it('allows only 3 attempts an hour', function () {
    foreach (range(1, 3) as $i) {
        $this->post('/break-glass', ['passphrase' => 'wrong', 'code' => '000000']);
    }

    $this->post('/break-glass', ['passphrase' => 'wrong', 'code' => '000000'])->assertStatus(429);
});

it('ends break-glass sessions after an hour', function () {
    $this->post('/break-glass', ['passphrase' => $this->issued['passphrase'], 'code' => breakGlassCode($this->issued)]);

    $this->travel(61)->minutes();
    $this->get('/home')->assertRedirect(route('login'));
    $this->assertGuest();
});

it('makes old envelopes stop working when the credentials are replaced', function () {
    $old = $this->issued;
    app(BreakGlass::class)->issueCredentials(franceEntity());

    $this->post('/break-glass', ['passphrase' => $old['passphrase'], 'code' => breakGlassCode($old)])->assertSessionHasErrors();
    $this->assertGuest();
    Mail::assertSent(SecurityAlert::class, fn (SecurityAlert $mail) => str_contains($mail->alertSubject, 'replaced'));
});

it('can never be used through Google sign-in', function () {
    $account = app(BreakGlass::class)->account();
    app(AccessContext::class)->runAsSystem(fn () => $account?->forceFill(['email' => 'break-glass@'.TEST_DOMAIN])->save());

    $google = (new User)->setRaw(['hd' => TEST_DOMAIN, 'email_verified' => true])
        ->map(['id' => 'google-bg', 'email' => 'break-glass@'.TEST_DOMAIN, 'name' => 'x']);

    expect(fn () => app(GoogleSignIn::class)->resolve($google))
        ->toThrow(SignInRefused::class, 'break-glass account cannot use Google sign-in');
});

it('coexists with the real Owner, and only one break-glass account can exist', function () {
    expect(app(AccessContext::class)->runAsSystem(fn () => Person::query()->where('role', 'owner')->count()))->toBe(2);

    expect(fn () => Person::factory()->breakGlass()->in(franceEntity())->create())->toThrow(QueryException::class);
    expect(fn () => Person::factory()->owner()->in(franceEntity())->create())->toThrow(QueryException::class);
});

it('lets nobody read the sealed credentials through the app, the Owner included', function () {
    $credential = app(AccessContext::class)->runAsSystem(fn () => BreakGlassCredential::query()->firstOrFail());

    expect(app(AccessContext::class)->runAs($this->owner, fn () => BreakGlassCredential::query()->count()))->toBe(0)
        ->and(Gate::forUser($this->owner)->allows('view', $credential))->toBeFalse()
        ->and(DB::table('break_glass_credentials')->value('passphrase_hash'))->not->toContain(substr($this->issued['passphrase'], 0, 5).'-')
        ->and(json_encode(DB::table('audit_events')->get()))->not->toContain($this->issued['passphrase']);
});

it('prints the credentials once from the setup command, after confirmation', function () {
    $this->artisan('finevents:break-glass:setup')
        ->expectsConfirmation('This REPLACES the break-glass credentials. The current sealed envelope will stop working. Continue?', 'yes')
        ->expectsOutputToContain('Passphrase:')
        ->expectsOutputToContain('Shown once')
        ->assertSuccessful();
});

it('records an alert that could not be sent instead of losing it', function () {
    config(['finevents.security_alert_emails' => []]);
    app(AccessContext::class)->runAsSystem(fn () => Person::query()->whereKey($this->owner->id)->update(['status' => 'suspended', 'email' => 'x@x.test']));
    DB::table('people')->where('id', $this->owner->id)->delete();

    $this->post('/break-glass', ['passphrase' => 'wrong', 'code' => '000000']);

    expect(DB::table('audit_events')->where('action', 'security_alert.not_sent')->exists())->toBeTrue();
});
