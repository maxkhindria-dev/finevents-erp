<?php

/*
| The audit log viewer and export (CLAUDE.md §2, §5.5).
*/

use App\Http\Controllers\Security\AuditLogController;
use App\Mail\SecurityAlert;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\AccessWorld;

require_once __DIR__.'/../../Support/helpers.php';

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    $this->world = AccessWorld::build();  // creating the test company fills the log
});

it('shows the audit log to the Owner and Super Admins only', function (string $viewer, int $status) {
    loginAs($this->world, $viewer, $this);

    $this->get('/audit-log')->assertStatus($status);
})->with([
    'owner' => ['owner', 200],
    'super admin' => ['super_admin', 200],
    'admin' => ['admin_fr', 403],
    'user' => ['user_fr', 403],
]);

it('lists entries newest first, with filters by type and person', function () {
    loginAs($this->world, 'owner', $this);
    $user = $this->world->people['user_fr'];

    $this->get('/audit-log')->assertOk()->assertSee('project.created')->assertSee('person.created');
    $this->get('/audit-log?category=project')->assertOk()->assertSee('project.created')->assertDontSee('person.created');
    $this->get('/audit-log?person='.$user->id)->assertOk()->assertSee('person.created');
});

it('never shows masked values in clear', function () {
    loginAs($this->world, 'owner', $this);

    $this->get('/audit-log?category=project')->assertOk()->assertSee('[encrypted]');
});

it('shows the result of the latest integrity check', function () {
    loginAs($this->world, 'owner', $this);
    $this->get('/audit-log')->assertSee('hasn\'t run yet', false);

    $this->artisan('finevents:audit:verify')->assertSuccessful();
    $this->get('/audit-log')->assertSee('entries intact');
});

it('alerts the Owner when the nightly integrity check fails', function () {
    DB::unprepared('DROP TRIGGER IF EXISTS audit_events_no_update');
    RefreshDatabaseState::$migrated = false;
    DB::table('audit_events')->where('seq', 2)->update(['action' => 'nothing.happened']);

    $this->artisan('finevents:audit:verify')->assertFailed();

    Mail::assertSent(SecurityAlert::class, fn (SecurityAlert $m) => str_contains($m->alertSubject, 'integrity check FAILED'));
    loginAs($this->world, 'owner', $this);
    $this->get('/audit-log')->assertSee('Integrity check FAILED');
});

it('lets only the Owner export the log, after a fresh check, and records and alerts the export', function () {
    loginAs($this->world, 'super_admin', $this);
    $this->get('/audit-log/export')->assertForbidden();

    loginAs($this->world, 'owner', $this, mfaMinutesAgo: 11);
    $this->get('/audit-log/export')->assertRedirect(route('passkeys.setup')); // no key yet: set one up first

    loginAs($this->world, 'owner', $this);
    $csv = $this->get('/audit-log/export?category=project')->assertOk()->streamedContent();

    expect($csv)->toContain('project.created')->not->toContain('person.created')
        ->and(DB::table('audit_events')->where('action', 'audit.exported')->exists())->toBeTrue();
    Mail::assertSent(SecurityAlert::class, fn (SecurityAlert $m) => $m->alertSubject === 'Audit log exported');
});

it('defuses spreadsheet formulas in exported cells', function (string $value, string $expected) {
    expect(AuditLogController::safeCell($value))->toBe($expected);
})->with([
    'formula' => ['=HYPERLINK("http://evil")', '\'=HYPERLINK("http://evil")'],
    'plus' => ['+1+1', '\'+1+1'],
    'at sign' => ['@SUM(A1)', '\'@SUM(A1)'],
    'normal text' => ['project.created', 'project.created'],
]);
