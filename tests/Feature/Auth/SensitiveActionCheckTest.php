<?php

/*
| Everyday sign-in is Google only (decided 1 Dec 2026). The ERP's own second
| factor is asked for only before sensitive actions, and only from people
| allowed to perform them (CLAUDE.md §5.1).
*/

use Illuminate\Support\Facades\DB;
use Tests\Support\AccessWorld;

require_once __DIR__.'/../../Support/helpers.php';

beforeEach(function () {
    $this->withoutVite();
    $this->world = AccessWorld::build();
});

it('refuses sensitive actions to people who may not do them, without asking them for any code', function (string $viewer) {
    // Never checked a second factor in this session.
    loginAs($this->world, $viewer, $this, mfaMinutesAgo: 9999);
    $target = $this->world->people['user_fr'];
    $self = $this->world->people[$viewer];

    // Refused outright: 403, or 404 for someone they can't even see.
    $refused = fn ($response) => expect($response->getStatusCode())->toBeIn([403, 404]);
    $refused($this->put("/people/{$self->id}/role", ['role' => 'admin']));
    $refused($this->post("/people/{$target->id}/offboard", ['confirm' => '1']));
    $refused($this->post("/people/{$target->id}/grants", ['field' => 'salaries', 'entity_id' => $target->primary_entity_id]));
    $refused($this->get('/audit-log/export'));

    expect(DB::table('mfa_credentials')->where('person_id', $self->id)->exists())->toBeFalse()
        ->and(DB::table('people')->where('id', $self->id)->value('role'))->toBe('user');
})->with(['user_fr', 'freelancer_fr']);

it('opens everyday pages without the ERP code', function (string $viewer) {
    loginAs($this->world, $viewer, $this, mfaMinutesAgo: 9999);

    $this->get('/home')->assertOk();
    $this->get('/projects')->assertOk();
})->with(['owner', 'admin_fr', 'user_fr']);

it('asks an Admin to set up an authenticator app before their first sensitive action, and changes nothing meanwhile', function () {
    loginAs($this->world, 'admin_fr', $this, mfaMinutesAgo: 9999);
    $user = $this->world->people['user_fr'];

    $this->from("/people/{$user->id}")
        ->post("/people/{$user->id}/offboard", ['confirm' => '1'])
        ->assertRedirect(route('mfa.setup'));

    expect(DB::table('people')->where('id', $user->id)->value('status'))->toBe('active')
        ->and(session('url.intended'))->toBe(url("/people/{$user->id}")); // back to the page, never replayed
});
