<?php

/*
| Refused pages are logged, and repeated ones alert the Owner (CLAUDE.md §5.5).
*/

use App\Mail\SecurityAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\AccessWorld;

require_once __DIR__.'/../../Support/helpers.php';

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    $this->world = AccessWorld::build();
});

it('logs every refused page and alerts when someone keeps probing', function () {
    config(['finevents.alert_thresholds.access_denied.count' => 3]);
    loginAs($this->world, 'user_fr', $this);

    foreach (range(1, 3) as $i) {
        $this->get('/people')->assertForbidden();
    }

    $denied = DB::table('audit_events')->where('action', 'access.denied')->get();
    expect($denied)->toHaveCount(3)
        ->and(json_decode($denied->first()->after, true))->toBe(['method' => 'GET', 'path' => '/people']);
    Mail::assertSent(SecurityAlert::class, fn (SecurityAlert $m) => $m->alertSubject === 'Repeated attempts to reach restricted pages');
});

it('does not log hidden records as refusals (they simply don\'t exist for that person)', function () {
    loginAs($this->world, 'admin_fr', $this);

    $this->get('/people/'.$this->world->people['user_uk']->id)->assertNotFound();

    expect(DB::table('audit_events')->where('action', 'access.denied')->count())->toBe(0);
});
