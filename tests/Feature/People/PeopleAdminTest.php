<?php

/*
| People admin screens (Phase 1 step 5), driven through the real pages as
| each person in the test company (tests/Support/AccessWorld.php).
*/

use App\Access\AccessContext;
use App\Auth\TwoFactor;
use App\Enums\PersonStatus;
use App\Enums\Role;
use App\Mail\SecurityAlert;
use App\Models\Person;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\AccessWorld;
use Tests\TestCase;

const PEOPLE_DOMAIN = 'finevents-example.test';

beforeEach(function () {
    config(['finevents.workspace_domain' => PEOPLE_DOMAIN]);
    $this->withoutVite();
    Mail::fake();
    $this->world = AccessWorld::build();
});

/** Signed in with a second factor checked just now. */
function signedInAs(AccessWorld $world, string $name, TestCase $test, int $mfaMinutesAgo = 0): Person
{
    $person = $world->person($name);
    $test->actingAs($person)->withSession([
        'signed_in_at' => now()->getTimestamp(),
        'mfa_verified_at' => now()->subMinutes($mfaMinutesAgo)->getTimestamp(),
    ]);

    return $person;
}

function personRow(int $id): ?object
{
    return DB::table('people')->where('id', $id)->first();
}

// --- The list ----------------------------------------------------------------

it('shows each admin exactly the people they may manage, and refuses everyone else', function (string $viewer, int $status, array $sees, array $doesNotSee) {
    signedInAs($this->world, $viewer, $this);
    $response = $this->get('/people')->assertStatus($status);

    foreach ($sees as $name) {
        $response->assertSee($this->world->people[$name]->full_name);
    }
    foreach ($doesNotSee as $name) {
        $response->assertDontSee($this->world->people[$name]->full_name);
    }
})->with([
    'owner sees everyone' => ['owner', 200, ['super_admin', 'admin_uk', 'user_fr', 'user_uk'], []],
    'France admin sees France only' => ['admin_fr', 200, ['user_fr', 'freelancer_fr'], ['user_uk', 'admin_uk', 'super_admin']],
    'UK admin sees UK and US' => ['admin_uk', 200, ['user_uk', 'super_admin'], ['user_fr', 'freelancer_fr']],
    'users cannot open the list' => ['user_fr', 403, [], []],
    'freelancers cannot open the list' => ['freelancer_fr', 403, [], []],
]);

it('hides people outside an admin\'s entities, even by direct link', function () {
    signedInAs($this->world, 'admin_fr', $this);

    $this->get('/people/'.$this->world->people['user_uk']->id)->assertNotFound();
    $this->get('/people/'.$this->world->people['user_fr']->id)->assertOk();
});

it('never lists the break-glass account', function () {
    $account = Person::factory()->breakGlass()->in($this->world->entities['FR'])->create();
    signedInAs($this->world, 'owner', $this);

    $this->get('/people')->assertOk()->assertDontSee($account->full_name);
});

// --- Inviting -----------------------------------------------------------------

it('lets an admin invite someone into their entity, always as a User with no project access', function () {
    signedInAs($this->world, 'admin_fr', $this);

    $this->post('/people', [
        'email' => 'New.Person@'.PEOPLE_DOMAIN,
        'full_name' => 'New Person',
        'entity_id' => $this->world->entities['FR']->id,
        'kind' => 'employee',
        'role' => 'owner',               // ignored: nobody can be invited above User
    ])->assertRedirect();

    $row = DB::table('people')->where('email', 'new.person@'.PEOPLE_DOMAIN)->first();
    expect($row->role)->toBe('user')
        ->and($row->status)->toBe('active')
        ->and(DB::table('project_members')->where('person_id', $row->id)->count())->toBe(0)
        ->and(DB::table('audit_events')->where('action', 'person.created')->where('target_id', $row->id)->exists())->toBeTrue();
});

it('refuses invitations that break the rules', function (string $viewer, array $input, string $errorOrStatus) {
    signedInAs($this->world, $viewer, $this);
    if (isset($input['entity_id']) && is_string($input['entity_id'])) {
        $input['entity_id'] = $this->world->entities[$input['entity_id']]->id;  // entity code → id
    }
    $input += [
        'email' => 'someone@'.PEOPLE_DOMAIN,
        'full_name' => 'Someone',
        'entity_id' => $this->world->entities['FR']->id,
        'kind' => 'employee',
    ];

    $response = $this->post('/people', $input);

    is_numeric($errorOrStatus) ? $response->assertStatus((int) $errorOrStatus) : $response->assertSessionHasErrors($errorOrStatus);
    expect(DB::table('people')->where('email', $input['email'])->exists())->toBeFalse();
})->with([
    'personal email address' => ['admin_fr', ['email' => 'someone@gmail.com'], 'email'],
    'France admin inviting into the UK' => ['admin_fr', ['entity_id' => 'UK'], '403'],
    'freelancer without an end date' => ['admin_fr', ['kind' => 'freelancer', 'access_expires_at' => ''], 'access_expires_at'],
    'freelancer for more than a year' => ['admin_fr', ['kind' => 'freelancer', 'access_expires_at' => now()->addYears(2)->toDateString()], 'access_expires_at'],
    'users cannot invite' => ['user_fr', [], '403'],
]);

it('refuses a second account for the same email address', function () {
    $existing = $this->world->person('user_fr');
    DB::table('people')->where('id', $existing->id)->update(['email' => 'taken@'.PEOPLE_DOMAIN]);
    signedInAs($this->world, 'owner', $this);

    $this->post('/people', ['email' => 'TAKEN@'.PEOPLE_DOMAIN, 'full_name' => 'X', 'entity_id' => $this->world->entities['FR']->id, 'kind' => 'employee'])
        ->assertSessionHasErrors('email');
});

// --- Roles ---------------------------------------------------------------------

it('lets a Super Admin promote a User to Admin, and emails the Owner', function () {
    signedInAs($this->world, 'super_admin', $this);
    $user = $this->world->people['user_fr'];

    $this->put("/people/{$user->id}/role", ['role' => 'admin'])->assertRedirect();

    expect(personRow($user->id)->role)->toBe('admin');
    Mail::assertSent(SecurityAlert::class, fn (SecurityAlert $m) => $m->alertSubject === 'Role changed');
    $event = DB::table('audit_events')->where('action', 'person.updated')->where('target_id', $user->id)->latest('seq')->first();
    expect(json_decode($event->after, true))->toBe(['role' => 'admin']);
});

it('refuses role changes beyond someone\'s powers', function (string $viewer, string $target, string $role) {
    signedInAs($this->world, $viewer, $this);
    $person = $this->world->people[$target];
    $before = personRow($person->id)->role;

    $this->put("/people/{$person->id}/role", ['role' => $role])->assertForbidden();

    expect(personRow($person->id)->role)->toBe($before);
    Mail::assertNothingSent();
})->with([
    'Super Admin creating a Super Admin' => ['super_admin', 'admin_uk', 'super_admin'],
    'Super Admin creating a second Owner' => ['super_admin', 'user_uk', 'owner'],
    'Admin promoting a User' => ['admin_fr', 'user_fr', 'admin'],
    'Owner changing their own role' => ['owner', 'owner', 'user'],
]);

it('asks for a fresh second-factor check before a role change, and changes nothing until then', function () {
    signedInAs($this->world, 'super_admin', $this, mfaMinutesAgo: 11);
    $user = $this->world->people['user_fr'];

    $this->from("/people/{$user->id}")->put("/people/{$user->id}/role", ['role' => 'admin'])
        ->assertRedirect(route('passkeys.setup')); // no key yet: set one up first

    expect(personRow($user->id)->role)->toBe('user')
        ->and(session('url.intended'))->toBe(url("/people/{$user->id}")); // back to the page, never replayed
});

// --- Entity access and sensitive permissions ------------------------------------

it('lets leadership give extra entity access, which then really changes what the person sees', function () {
    signedInAs($this->world, 'owner', $this);
    $user = $this->world->people['admin_fr'];

    $this->put("/people/{$user->id}/entities", ['entities' => [$this->world->entities['UK']->id]])->assertRedirect();

    $visible = app(AccessContext::class)->runAs($this->world->person('admin_fr'), fn () => Project::query()->pluck('name')->sort()->values()->all());
    expect($visible)->toBe(['A_FR', 'A_UK', 'X_FR', 'X_UK']);
    expect(DB::table('audit_events')->where('action', 'person.entity_access_changed')->exists())->toBeTrue();
    Mail::assertSent(SecurityAlert::class, fn (SecurityAlert $m) => $m->alertSubject === 'Entity access changed');
});

it('lets leadership grant and remove sensitive permissions, emailing the Owner each time', function () {
    signedInAs($this->world, 'super_admin', $this);
    $admin = $this->world->people['admin_fr'];

    $this->post("/people/{$admin->id}/grants", ['field' => 'day_rates', 'entity_id' => $this->world->entities['FR']->id])->assertRedirect();
    $grant = DB::table('sensitive_grants')->where('person_id', $admin->id)->where('field', 'day_rates')->first();
    expect($grant)->not->toBeNull();

    $this->delete("/people/{$admin->id}/grants/{$grant->id}")->assertRedirect();
    expect(DB::table('sensitive_grants')->where('id', $grant->id)->exists())->toBeFalse();
    Mail::assertSent(SecurityAlert::class, 2);
});

it('refuses entity access and sensitive permissions from admins', function () {
    signedInAs($this->world, 'admin_fr', $this);
    $user = $this->world->people['user_fr'];

    $this->put("/people/{$user->id}/entities", ['entities' => [$this->world->entities['UK']->id]])->assertForbidden();
    $this->post("/people/{$user->id}/grants", ['field' => 'salaries', 'entity_id' => $this->world->entities['FR']->id])->assertForbidden();
});

// --- Offboarding and second-factor reset ----------------------------------------

it('offboards in one click: blocked, signed out everywhere, keys and permissions removed', function () {
    $freelancer = $this->world->people['freelancer_fr'];
    app(TwoFactor::class)->enrolSealed($freelancer, app(TwoFactor::class)->newSecret());
    DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $freelancer->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
    DB::table('sensitive_grants')->insert(['person_id' => $freelancer->id, 'field' => 'day_rates', 'entity_id' => $this->world->entities['FR']->id, 'created_at' => now(), 'updated_at' => now()]);

    signedInAs($this->world, 'admin_fr', $this);
    $this->post("/people/{$freelancer->id}/offboard", ['confirm' => '1'])->assertRedirect();

    expect(personRow($freelancer->id)->status)->toBe(PersonStatus::Offboarded->value)
        ->and(DB::table('sessions')->where('user_id', $freelancer->id)->count())->toBe(0)
        ->and(DB::table('mfa_credentials')->where('person_id', $freelancer->id)->count())->toBe(0)
        ->and(DB::table('sensitive_grants')->where('person_id', $freelancer->id)->count())->toBe(0)
        ->and(DB::table('audit_events')->where('action', 'person.offboarded')->exists())->toBeTrue();
    Mail::assertSent(SecurityAlert::class, fn (SecurityAlert $m) => $m->alertSubject === 'Person offboarded');
});

it('refuses offboarding beyond someone\'s powers', function (string $viewer, string $target, int $status) {
    signedInAs($this->world, $viewer, $this);
    $person = $this->world->people[$target];

    $this->post("/people/{$person->id}/offboard", ['confirm' => '1'])->assertStatus($status);
    expect(personRow($person->id)->status)->toBe('active');
})->with([
    'admin offboarding an admin in another entity (hidden)' => ['admin_fr', 'admin_uk', 404],
    'admin offboarding the Owner (visible in France)' => ['admin_fr', 'owner', 403],
    'Super Admin offboarding the Owner' => ['super_admin', 'owner', 403],
    'Owner offboarding themselves' => ['owner', 'owner', 403],
    'user offboarding a colleague (users can\'t even see colleagues)' => ['user_fr', 'freelancer_fr', 404],
]);

it('resets a lost second factor so the person sets it up again', function () {
    $user = $this->world->people['user_fr'];
    app(TwoFactor::class)->enrolSealed($user, app(TwoFactor::class)->newSecret());
    signedInAs($this->world, 'admin_fr', $this);

    $this->post("/people/{$user->id}/reset-second-factor", ['confirm' => '1'])->assertRedirect();

    expect(DB::table('mfa_credentials')->where('person_id', $user->id)->count())->toBe(0);
    Mail::assertSent(SecurityAlert::class, fn (SecurityAlert $m) => $m->alertSubject === 'Two-step verification reset');
});

it('lets only the Owner reset a Super Admin\'s keys, and nobody reset the Owner\'s', function () {
    signedInAs($this->world, 'super_admin', $this);
    $this->post('/people/'.$this->world->people['owner']->id.'/reset-second-factor', ['confirm' => '1'])->assertForbidden();

    signedInAs($this->world, 'owner', $this);
    $this->post('/people/'.$this->world->people['super_admin']->id.'/reset-second-factor', ['confirm' => '1'])->assertRedirect();
});

// --- The very first account -----------------------------------------------------

it('creates the Owner once, from the command line only', function () {
    DB::table('people')->where('id', $this->world->people['owner']->id)->delete();

    $this->artisan('finevents:owner:create', ['email' => 'max@gmail.com', 'name' => 'Max'])->assertFailed();
    $this->artisan('finevents:owner:create', ['email' => 'max@'.PEOPLE_DOMAIN, 'name' => 'Max'])->assertSuccessful();
    $this->artisan('finevents:owner:create', ['email' => 'other@'.PEOPLE_DOMAIN, 'name' => 'Other'])->assertFailed();

    expect(DB::table('people')->where('role', Role::Owner->value)->where('is_break_glass', false)->pluck('email')->all())
        ->toBe(['max@'.PEOPLE_DOMAIN]);
});

it('does nothing destructive without the confirmation box ticked', function (string $action) {
    $user = $this->world->people['user_fr'];
    signedInAs($this->world, 'admin_fr', $this);

    $this->post("/people/{$user->id}/{$action}")->assertSessionHasErrors('confirm');

    expect(personRow($user->id)->status)->toBe('active');
    Mail::assertNothingSent();
})->with(['offboard', 'reset-second-factor']);
