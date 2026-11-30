<?php

/*
| Organisation, client and project screens (Phase 1 step 7), driven through
| the real pages as each person in the test company.
*/

use App\Access\AccessContext;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Tests\Support\AccessWorld;

require_once __DIR__.'/../../Support/helpers.php';

beforeEach(function () {
    $this->withoutVite();
    $this->world = AccessWorld::build();
});

// --- Lists show only what each person may see -----------------------------------

it('lists exactly the projects each person may see', function (string $viewer, array $sees, array $doesNotSee) {
    loginAs($this->world, $viewer, $this);
    $page = $this->get('/projects')->assertOk();

    foreach ($sees as $p) {
        $page->assertSee($this->world->projects[$p]->code);
    }
    foreach ($doesNotSee as $p) {
        $page->assertDontSee($this->world->projects[$p]->code);
    }
})->with([
    'owner' => ['owner', ['A_FR', 'X_UK', 'A_US'], []],
    'France admin' => ['admin_fr', ['A_FR', 'X_FR'], ['A_UK', 'X_US']],
    'France user on one project' => ['user_fr', ['A_FR'], ['X_FR', 'A_UK']],
    'freelancer' => ['freelancer_fr', ['A_FR'], ['X_FR']],
    'unassigned UK user' => ['user_uk', [], ['A_UK', 'X_UK']],
]);

it('answers "not found" for projects and clients a person can\'t see, even by direct link', function () {
    loginAs($this->world, 'user_fr', $this);

    $this->get('/projects/'.$this->world->projects['X_FR']->id)->assertNotFound();
    $this->get('/clients/'.$this->world->clients['CA_UK']->id)->assertNotFound();
    $this->get('/projects/'.$this->world->projects['A_FR']->id)->assertOk();
});

// --- Creating projects ----------------------------------------------------------

it('creates a project with the next code for its entity', function () {
    loginAs($this->world, 'admin_fr', $this);
    $year = now()->format('Y');
    // The next number follows the highest existing one (gaps are fine; numbers never repeat).
    $before = (int) substr((string) DB::table('projects')->where('code', 'like', "FR-{$year}-%")->max('code'), -3);

    $this->post('/projects', ['client_id' => $this->world->clients['CA_FR']->id, 'name' => 'Investor Day', 'venue' => 'Paris'])->assertRedirect();
    $this->post('/projects', ['client_id' => $this->world->clients['CX_FR']->id, 'name' => 'Dinner'])->assertRedirect();

    $codes = DB::table('projects')->whereIn('name', ['Investor Day', 'Dinner'])->orderBy('id')->pluck('code')->all();
    expect($codes)->toBe([
        sprintf('FR-%s-%03d', $year, $before + 1),
        sprintf('FR-%s-%03d', $year, $before + 2),
    ]);
    expect(DB::table('audit_events')->where('action', 'project.created')->count())->toBeGreaterThanOrEqual(8);
});

it('refuses to create projects outside someone\'s scope', function (string $viewer, string $client, int $status) {
    loginAs($this->world, $viewer, $this);

    $this->post('/projects', ['client_id' => $this->world->clients[$client]->id, 'name' => 'Sneaky'])->assertStatus($status);
    expect(DB::table('projects')->where('name', 'Sneaky')->exists())->toBeFalse();
})->with([
    'France admin, UK client (hidden)' => ['admin_fr', 'CA_UK', 404],
    'user, own client' => ['user_fr', 'CA_FR', 403],
    'freelancer' => ['freelancer_fr', 'CA_FR', 403],
]);

it('checks dates and Drive folder IDs', function () {
    loginAs($this->world, 'admin_fr', $this);
    $project = $this->world->projects['A_FR'];

    $this->put("/projects/{$project->id}", ['name' => 'X', 'status' => 'active', 'starts_on' => '2027-05-10', 'ends_on' => '2027-05-01'])
        ->assertSessionHasErrors('ends_on');
    $this->put("/projects/{$project->id}", ['name' => 'X', 'status' => 'active', 'drive_folder_id' => 'https://evil.example/x'])
        ->assertSessionHasErrors('drive_folder_id');
});

// --- Budgets (sensitive) -----------------------------------------------------

it('shows and lets people edit the budget only with the deal-values permission', function (string $viewer, string $project, bool $sees, int $saveStatus) {
    loginAs($this->world, $viewer, $this);
    $p = $this->world->projects[$project];

    $page = $this->get("/projects/{$p->id}")->assertOk();
    $sees ? $page->assertSee('Restricted') : $page->assertDontSee('Restricted');

    $this->put("/projects/{$p->id}/budget", ['budget' => '150000'])->assertStatus($saveStatus);
})->with([
    'super admin' => ['super_admin', 'A_UK', true, 302],
    'France admin with France grant' => ['admin_fr', 'A_FR', true, 302],
    'UK admin whose grant expired' => ['admin_uk', 'A_UK', false, 403],
    'user on the project' => ['user_fr', 'A_FR', false, 403],
    'freelancer on the project' => ['freelancer_fr', 'A_FR', false, 403],
]);

it('stores budgets encrypted', function () {
    loginAs($this->world, 'admin_fr', $this);
    $p = $this->world->projects['A_FR'];

    $this->put("/projects/{$p->id}/budget", ['budget' => '123456.78'])->assertRedirect();

    expect(DB::table('project_financials')->where('project_id', $p->id)->value('budget'))->not->toContain('123456');
    $this->get("/projects/{$p->id}")->assertSee('123,456.78 EUR');
});

// --- Teams on projects and clients ---------------------------------------------

it('puts people on a project, which then lets them see it, and logs the change', function () {
    loginAs($this->world, 'admin_fr', $this);
    $project = $this->world->projects['X_FR'];
    $freelancer = $this->world->people['freelancer_fr'];

    $this->put("/projects/{$project->id}/members", ['members' => [$freelancer->id]])->assertRedirect();

    $visible = app(AccessContext::class)->runAs($this->world->person('freelancer_fr'), fn () => Project::query()->pluck('name')->sort()->values()->all());
    expect($visible)->toBe(['A_FR', 'X_FR'])
        ->and(DB::table('audit_events')->where('action', 'project.members_changed')->where('target_id', $project->id)->exists())->toBeTrue();
});

it('only adds people the admin can see to a team', function () {
    loginAs($this->world, 'admin_fr', $this);
    $project = $this->world->projects['X_FR'];

    $this->put("/projects/{$project->id}/members", ['members' => [$this->world->people['user_uk']->id, $this->world->people['user_fr']->id]]);

    expect(DB::table('project_members')->where('project_id', $project->id)->pluck('person_id')->all())
        ->toBe([$this->world->people['user_fr']->id]);
});

it('refuses team changes from people who can\'t manage the project', function () {
    loginAs($this->world, 'user_fr', $this);

    $this->put('/projects/'.$this->world->projects['A_FR']->id.'/members', ['members' => []])->assertForbidden();
    expect(DB::table('project_members')->where('project_id', $this->world->projects['A_FR']->id)->count())->toBe(4);
});

// --- Clients ---------------------------------------------------------------------

it('lets admins add clients in their own entities only', function () {
    loginAs($this->world, 'admin_fr', $this);
    $this->post('/clients', ['entity_id' => $this->world->entities['FR']->id, 'name' => 'Banque Exemple'])->assertRedirect();
    $this->post('/clients', ['entity_id' => $this->world->entities['UK']->id, 'name' => 'Example Bank UK'])->assertForbidden();

    loginAs($this->world, 'user_fr', $this);
    $this->get('/clients/new')->assertForbidden();

    expect(DB::table('clients')->where('name', 'Banque Exemple')->exists())->toBeTrue()
        ->and(DB::table('clients')->where('name', 'Example Bank UK')->exists())->toBeFalse();
});

it('logs changes to who may see a client', function () {
    loginAs($this->world, 'admin_fr', $this);
    $client = $this->world->clients['CX_FR'];

    $this->put("/clients/{$client->id}/members", ['members' => [$this->world->people['freelancer_fr']->id]])->assertRedirect();

    expect(DB::table('audit_events')->where('action', 'client.members_changed')->exists())->toBeTrue();
});

// --- Organisation -------------------------------------------------------------------

it('keeps entity settings and teams for leadership', function () {
    $france = $this->world->entities['FR'];

    loginAs($this->world, 'admin_fr', $this);
    $this->put("/entities/{$france->id}", ['name' => 'X', 'currency' => 'USD', 'accounting_system' => 'xero'])->assertForbidden();
    $this->post('/teams', ['entity_id' => $france->id, 'name' => 'Events'])->assertForbidden();

    loginAs($this->world, 'super_admin', $this);
    $this->post('/teams', ['entity_id' => $france->id, 'name' => 'Events'])->assertRedirect();
    $this->put("/entities/{$france->id}", ['name' => 'FinEvents France SAS', 'currency' => 'EUR', 'accounting_system' => 'pennylane'])->assertRedirect();

    expect(DB::table('teams')->where('name', 'Events')->exists())->toBeTrue()
        ->and(DB::table('entities')->where('id', $france->id)->value('name'))->toBe('FinEvents France SAS');
});
