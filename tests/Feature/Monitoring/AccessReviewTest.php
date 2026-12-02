<?php

/*
| The quarterly access review (CLAUDE.md §2).
*/

use App\Mail\SecurityAlert;
use App\Models\Person;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\AccessWorld;

require_once __DIR__.'/../../Support/helpers.php';

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    $this->world = AccessWorld::build();
});

it('is open to the Owner and Super Admins only', function (string $viewer, int $status) {
    loginAs($this->world, $viewer, $this);

    $this->get('/access-review')->assertStatus($status);
})->with([
    'owner' => ['owner', 200],
    'super admin' => ['super_admin', 200],
    'admin' => ['admin_fr', 403],
    'user' => ['user_fr', 403],
]);

it('lists every account with its access, and flags the ones to look at', function () {
    $entity = $this->world->entities['FR'];
    Person::factory()->in($entity)->create(['full_name' => 'Ghost Account', 'created_at' => now()->subDays(40)]);
    Person::factory()->in($entity)->create(['full_name' => 'Long Gone', 'last_login_at' => now()->subDays(120)]);
    Person::factory()->freelancer('+5 days')->in($entity)->create(['full_name' => 'Ending Soon']);
    loginAs($this->world, 'super_admin', $this);

    $this->get('/access-review')->assertOk()
        ->assertSee($this->world->people['user_uk']->full_name)
        ->assertSee('Never signed in (invited over 30 days ago)')
        ->assertSee('No sign-in for over 90 days')
        ->assertSee('Freelancer access ends within 14 days')
        ->assertSee('Deal values and budgets (FR)');
});

it('signs off once per quarter, freezing a snapshot, after a fresh check, and alerts the Owner', function () {
    loginAs($this->world, 'super_admin', $this, mfaMinutesAgo: 11);
    $this->post('/access-review', ['confirm' => '1'])->assertRedirect(route('passkeys.setup')); // no key yet: set one up first
    expect(DB::table('access_reviews')->count())->toBe(0);

    loginAs($this->world, 'super_admin', $this);
    $this->post('/access-review', ['notes' => ''])->assertSessionHasErrors('confirm');
    $this->post('/access-review', ['confirm' => '1', 'notes' => 'Removed two leavers'])->assertRedirect();

    $review = DB::table('access_reviews')->first();
    expect($review->period)->toBe(now()->format('Y').'-Q'.now()->quarter)
        ->and(count(json_decode($review->snapshot, true)))->toBeGreaterThanOrEqual(9)
        ->and(DB::table('audit_events')->where('action', 'access_review.created')->exists())->toBeTrue();
    Mail::assertSent(SecurityAlert::class, fn (SecurityAlert $m) => str_contains($m->alertSubject, 'signed off'));

    $this->post('/access-review', ['confirm' => '1'])->assertSessionHasErrors('confirm');
    expect(DB::table('access_reviews')->count())->toBe(1);
});

it('keeps the frozen copy unchanged when people change afterwards', function () {
    loginAs($this->world, 'owner', $this);
    $this->post('/access-review', ['confirm' => '1']);
    $review = DB::table('access_reviews')->first();
    DB::table('people')->where('id', $this->world->people['user_uk']->id)->update(['full_name' => 'Renamed Later']);

    $this->get('/access-review/'.$review->id)->assertOk()
        ->assertSee($this->world->people['user_uk']->full_name)
        ->assertDontSee('Renamed Later');
});

it('reminds leadership when the review is overdue, and only then', function () {
    $this->travelTo(now()->firstOfQuarter()->addDays(3));
    $this->artisan('finevents:access-review:remind')->expectsOutputToContain('not due yet');
    Mail::assertNothingSent();

    $this->travelTo(now()->firstOfQuarter()->addDays(20));
    $this->artisan('finevents:access-review:remind')->expectsOutputToContain('reminder sent');
    Mail::assertSent(SecurityAlert::class, fn (SecurityAlert $m) => str_contains($m->alertSubject, 'is due'));
});
