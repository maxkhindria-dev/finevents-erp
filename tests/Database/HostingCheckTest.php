<?php

/*
| The deployment check (finevents:db:check), run after migrations on every
| deployment. Needs MySQL with the real logins and databases, like PrivilegesTest.
*/

use Illuminate\Support\Facades\DB;

beforeEach(function () {
    if (! getenv('FINEVENTS_PRIVILEGE_TESTS') || DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Needs MySQL with real app/sensitive/migrator logins (runs in CI).');
    }

    config(['finevents.sensitive_connection' => 'mysql_sensitive']);
});

afterEach(function () {
    DB::purge('mysql');
    DB::purge('mysql_sensitive');
});

it('passes on a correctly prepared layout', function () {
    $this->artisan('finevents:db:check')
        ->expectsOutputToContain('PASS  The app login connects')
        ->expectsOutputToContain('PASS  The sensitive login connects')
        ->expectsOutputToContain('PASS  Sensitive tables are in their own database, and only there')
        ->expectsOutputToContain("PASS  The app login can't read the sensitive database")
        ->expectsOutputToContain("PASS  The sensitive login can't read the main database")
        ->expectsOutputToContain('PASS  Triggers protect the audit log')
        ->expectsOutputToContain('All checks passed')
        ->assertSuccessful();
});

it('fails when the sensitive login is wrong', function () {
    config(['database.connections.mysql_sensitive.password' => 'wrong-password']);

    $this->artisan('finevents:db:check')
        ->expectsOutputToContain('FAIL  The sensitive login connects')
        ->expectsOutputToContain('must not go live')
        ->assertFailed();
});

it('fails when the app login can reach the sensitive database', function () {
    // The migrator can see both databases: it stands in for an over-powered app login.
    config([
        'database.connections.mysql.username' => config('database.connections.mysql_migrator.username'),
        'database.connections.mysql.password' => config('database.connections.mysql_migrator.password'),
    ]);
    DB::purge('mysql');

    $this->artisan('finevents:db:check')
        ->expectsOutputToContain("FAIL  The app login can't read the sensitive database")
        ->assertFailed();
});

it('fails when sensitive tables share the main database', function () {
    config(['database.connections.mysql_sensitive.database' => config('database.connections.mysql.database')]);
    DB::purge('mysql_sensitive');

    $this->artisan('finevents:db:check')
        ->expectsOutputToContain('FAIL  Sensitive tables are in their own database')
        ->assertFailed();
});

it('refuses to run when no sensitive connection is configured', function () {
    config(['finevents.sensitive_connection' => null]);

    $this->artisan('finevents:db:check')
        ->expectsOutputToContain('DB_SENSITIVE_CONNECTION is not set')
        ->assertFailed();
});
