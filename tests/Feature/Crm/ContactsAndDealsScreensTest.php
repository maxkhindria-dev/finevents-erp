<?php

/*
| Phase 2, step 2a: contacts, deals, deal values and client owners, driven
| through the real pages as each person in the test company.
*/

use App\Access\AccessContext;
use App\Models\DealFinancial;
use Illuminate\Support\Facades\DB;
use Tests\Support\AccessWorld;

require_once __DIR__.'/../../Support/helpers.php';

beforeEach(function () {
    $this->withoutVite();
    $this->world = AccessWorld::build();
    DB::table('deal_financials')->update(['currency' => 'EUR']);
});

function stageId(string $name): int
{
    return (int) DB::table('deal_stages')->where('name', $name)->value('id');
}

// --- Lists show only what each person may see -------------------------------------

it('lists exactly the contacts and deals of the clients each person can see', function (string $viewer, array $sees, array $doesNotSee) {
    loginAs($this->world, $viewer, $this);
    $contacts = $this->get('/contacts')->assertOk();
    $deals = $this->get('/deals')->assertOk();

    foreach ($sees as $c) {
        $contacts->assertSee("Contact of {$c}");
        $deals->assertSee("Deal with {$c}");
    }
    foreach ($doesNotSee as $c) {
        $contacts->assertDontSee("Contact of {$c}");
        $deals->assertDontSee("Deal with {$c}");
    }
})->with([
    'France admin' => ['admin_fr', ['CA_FR', 'CX_FR'], ['CA_UK', 'CX_US']],
    'user on one project plus one client' => ['user_fr', ['CA_FR', 'CX_FR'], ['CA_UK']],
    'freelancer' => ['freelancer_fr', ['CA_FR'], ['CX_FR', 'CA_UK']],
    'unassigned UK user' => ['user_uk', [], ['CA_UK', 'CX_UK']],
]);

it('answers "not found" for contacts and deals a person can\'t see, even by direct link', function () {
    loginAs($this->world, 'user_fr', $this);

    $this->get('/contacts/'.$this->world->contacts['CA_UK']->id)->assertNotFound();
    $this->get('/deals/'.$this->world->deals['CX_US']->id)->assertNotFound();
    $this->get('/contacts/'.$this->world->contacts['CA_FR']->id)->assertOk();
});

// --- Deal values: employees yes, freelancers never ---------------------------------

it('shows deal values to employees and never to freelancers, on every page', function (string $viewer, bool $seesValues) {
    $value = DB::table('deal_financials')->where('deal_id', $this->world->deals['CA_FR']->id)->value('id');
    $financial = app(AccessContext::class)->runAsSystem(fn () => DealFinancial::query()->findOrFail($value));
    $financial->forceFill(['value' => '123456.00', 'expected_margin' => '31.5'])->save();
    $formatted = '123,456 EUR';

    loginAs($this->world, $viewer, $this);
    $pages = [
        $this->get('/deals')->assertOk(),
        $this->get('/deals/'.$this->world->deals['CA_FR']->id)->assertOk(),
        $this->get('/clients/'.$this->world->clients['CA_FR']->id)->assertOk(),
    ];

    foreach ($pages as $page) {
        $seesValues ? $page->assertSee($formatted) : $page->assertDontSee($formatted);
    }
    $seesValues ? $pages[1]->assertSee('31.5%') : $pages[1]->assertDontSee('31.5%');
})->with([
    'France user' => ['user_fr', true],
    'France admin' => ['admin_fr', true],
    'freelancer on the same client' => ['freelancer_fr', false],
]);

it('stores deal values and margins encrypted, in the sensitive table', function () {
    loginAs($this->world, 'user_fr', $this);

    $this->post('/deals', [
        'client_id' => $this->world->clients['CX_FR']->id, 'title' => 'Investor Day 2027',
        'deal_stage_id' => stageId('Proposal sent'), 'value' => '98765.43', 'currency' => 'EUR',
        'probability' => '50', 'expected_margin' => '28',
    ])->assertRedirect();

    $deal = DB::table('deals')->where('title', 'Investor Day 2027')->first();
    $row = DB::table('deal_financials')->where('deal_id', $deal->id)->first();

    expect($row->value)->not->toContain('98765')
        ->and($row->expected_margin)->not->toContain('28')
        ->and((int) $row->probability)->toBe(50)
        ->and((int) $deal->owner_person_id)->toBe($this->world->people['user_fr']->id);
    $this->get('/deals/'.$deal->id)->assertSee('98,765 EUR')->assertSee('28.0%');
});

// --- Creating and changing ----------------------------------------------------------

it('lets employees add contacts and deals to clients they can see, and logs it', function () {
    loginAs($this->world, 'user_fr', $this);

    $this->post('/contacts', ['client_id' => $this->world->clients['CX_FR']->id, 'full_name' => 'Claire Example', 'email' => 'Claire@Bank.Example'])
        ->assertRedirect();

    $contact = DB::table('contacts')->where('full_name', 'Claire Example')->first();
    expect($contact->email)->toBe('claire@bank.example')
        ->and(DB::table('audit_events')->where('action', 'contact.created')->where('target_id', $contact->id)->exists())->toBeTrue();
});

it('refuses freelancers and hidden clients', function (string $viewer, string $client, int $status) {
    loginAs($this->world, $viewer, $this);

    $this->post('/contacts', ['client_id' => $this->world->clients[$client]->id, 'full_name' => 'Sneaky Contact'])->assertStatus($status);
    $this->post('/deals', ['client_id' => $this->world->clients[$client]->id, 'title' => 'Sneaky Deal', 'deal_stage_id' => stageId('Lead')])->assertStatus($status);

    expect(DB::table('contacts')->where('full_name', 'Sneaky Contact')->exists())->toBeFalse()
        ->and(DB::table('deals')->where('title', 'Sneaky Deal')->exists())->toBeFalse();
})->with([
    'freelancer on their own client' => ['freelancer_fr', 'CA_FR', 403],
    'user on a hidden client' => ['user_fr', 'CA_UK', 404],
]);

it('refuses freelancers the edit pages, even for their own client', function () {
    loginAs($this->world, 'freelancer_fr', $this);

    $this->get('/contacts/new')->assertForbidden();
    $this->get('/deals/'.$this->world->deals['CA_FR']->id.'/edit')->assertForbidden();
    $this->put('/deals/'.$this->world->deals['CA_FR']->id, ['title' => 'x', 'deal_stage_id' => stageId('Won')])->assertForbidden();
});

it('logs every move of a deal through the pipeline', function () {
    loginAs($this->world, 'admin_fr', $this);
    $deal = $this->world->deals['CA_FR'];

    $this->put("/deals/{$deal->id}", ['title' => $deal->title, 'deal_stage_id' => stageId('Won')])->assertRedirect();

    $event = DB::table('audit_events')->where('action', 'deal.updated')->where('target_id', $deal->id)->latest('seq')->first();
    expect(json_decode((string) $event->after, true)['deal_stage_id'])->toBe(stageId('Won'));
});

it('keeps the existing value when the money fields are not on the form', function () {
    loginAs($this->world, 'admin_fr', $this);
    $deal = $this->world->deals['CA_FR'];
    $before = DB::table('deal_financials')->where('deal_id', $deal->id)->value('value');

    $this->put("/deals/{$deal->id}", ['title' => 'Renamed', 'deal_stage_id' => stageId('Meeting')])->assertRedirect();

    expect(DB::table('deal_financials')->where('deal_id', $deal->id)->value('value'))->toBe($before);
});

it('checks contact and client details', function () {
    loginAs($this->world, 'admin_fr', $this);
    $client = $this->world->clients['CA_FR'];

    $this->post('/contacts', ['client_id' => $client->id, 'full_name' => 'X', 'phone' => '<script>'])->assertSessionHasErrors('phone');
    $this->post('/contacts', ['client_id' => $client->id, 'full_name' => 'X', 'linkedin_url' => 'https://evil.example/in/x'])->assertSessionHasErrors('linkedin_url');
    $this->put("/clients/{$client->id}", ['name' => 'X', 'website' => 'javascript:alert(1)'])->assertSessionHasErrors('website');
    $this->put("/clients/{$client->id}", ['name' => 'X', 'status' => 'vip'])->assertSessionHasErrors('status');
});

// --- Owners and co-owners --------------------------------------------------------------

it('lets an admin set the owner and co-owners, who then see the client, and logs it', function () {
    loginAs($this->world, 'admin_fr', $this);
    $client = $this->world->clients['CX_FR'];
    $userFr = $this->world->people['user_fr'];
    $freelancer = $this->world->people['freelancer_fr'];

    $this->put("/clients/{$client->id}/owners", ['owner_person_id' => $userFr->id, 'co_owners' => [$freelancer->id, $this->world->people['user_uk']->id]])
        ->assertRedirect();

    expect((int) DB::table('clients')->where('id', $client->id)->value('owner_person_id'))->toBe($userFr->id)
        // Only people the admin can see: user_uk (UK) is silently left out.
        ->and(DB::table('client_co_owners')->where('client_id', $client->id)->pluck('person_id')->map(fn ($id) => (int) $id)->all())->toBe([$freelancer->id])
        ->and(DB::table('audit_events')->where('action', 'client.co_owners_changed')->where('target_id', $client->id)->exists())->toBeTrue();

    loginAs($this->world, 'freelancer_fr', $this);
    $this->get("/clients/{$client->id}")->assertOk()->assertSee('Lucie User');   // the owner's name, shown to a co-owner
});

it('refuses owner changes from people who don\'t manage the client', function () {
    loginAs($this->world, 'user_fr', $this);

    $this->put('/clients/'.$this->world->clients['CA_FR']->id.'/owners', ['owner_person_id' => $this->world->people['user_fr']->id])->assertForbidden();
});

it('opens every add and edit page for an employee', function () {
    loginAs($this->world, 'admin_fr', $this);
    $client = $this->world->clients['CA_FR'];

    $this->get("/contacts/new?client={$client->id}")->assertOk()->assertSee('Add a contact');
    $this->get('/contacts/'.$this->world->contacts['CA_FR']->id.'/edit')->assertOk()->assertSee('Relationship owner');
    $this->get("/deals/new?client={$client->id}")->assertOk()->assertSee('Value and margin');
    $this->get('/deals/'.$this->world->deals['CA_FR']->id.'/edit')->assertOk()->assertSee('Margin %');
    $this->get("/clients/{$client->id}/edit")->assertOk()->assertSee('Website');
    $this->get("/clients/{$client->id}")->assertOk()->assertSee('Owner and co-owners')->assertSee('Contact of CA_FR');
    $this->get('/deals?stage='.stageId('Lead').'&q=CA_FR')->assertOk()->assertSee('Deal with CA_FR');
});
