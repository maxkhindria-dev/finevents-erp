<?php

/*
| The hosting check (finevents:db:check) that runs once on a new environment.
| Needs MySQL with the real app/sensitive/migrator logins, like PrivilegesTest.
*/

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    if (! getenv('FINEVENTS_PRIVILEGE_TESTS') || DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Needs MySQL with real app/sensitive/migrator logins (runs in CI).');
    }
});

it('passes on a correctly prepared database and leaves nothing behind', function () {
    $this->artisan('finevents:db:check')
        ->expectsOutputToContain('PASS  The app login connects')
        ->expectsOutputToContain('PASS  The sensitive login connects')
        ->expectsOutputToContain('PASS  The migrator login can create triggers')
        ->expectsOutputToContain('PASS  The migrator login can set table-by-table permissions')
        ->expectsOutputToContain("PASS  The migrator login can reset a login's permissions")
        ->expectsOutputToContain('All checks passed')
        ->assertSuccessful();

    expect(Schema::connection('mysql_migrator')->hasTable('_finevents_hosting_check'))->toBeFalse()
        // The temporary login is gone too: dropping it again is refused.
        ->and(fn () => DB::connection('mysql_migrator')->statement("DROP USER '_fe_hosting_check'@'%'"))->toThrow(QueryException::class);
});

it('fails clearly when a login is wrong', function () {
    config(['database.connections.mysql_sensitive.password' => 'wrong-password']);

    $this->artisan('finevents:db:check')
        ->expectsOutputToContain('FAIL  The sensitive login connects')
        ->expectsOutputToContain('Do not migrate')
        ->assertFailed();

    DB::purge('mysql_sensitive');
});

it('fails clearly when the migrator may not grant permissions', function () {
    // The app login stands in for a migrator without GRANT OPTION.
    $this->artisan('finevents:db:check', ['--connection' => 'mysql'])
        ->expectsOutputToContain('FAIL  The migrator login can set table-by-table permissions')
        ->assertFailed();
});

it('fails clearly when the migrator may not reset logins, and leaves no temporary login behind', function () {
    DB::connection('mysql_migrator')->statement('DROP USER IF EXISTS fe_check_nocreate');
    DB::connection('mysql_migrator')->statement("CREATE USER fe_check_nocreate IDENTIFIED BY 'local-only-check'");
    $db = DB::connection('mysql_migrator')->getDatabaseName();
    DB::connection('mysql_migrator')->statement("GRANT ALL PRIVILEGES ON `{$db}`.* TO fe_check_nocreate WITH GRANT OPTION");

    config(['database.connections.check_nocreate' => array_merge(config('database.connections.mysql_migrator'), [
        'username' => 'fe_check_nocreate', 'password' => 'local-only-check',
    ])]);

    try {
        $this->artisan('finevents:db:check', ['--connection' => 'check_nocreate'])
            ->expectsOutputToContain('PASS  The migrator login can set table-by-table permissions')
            ->expectsOutputToContain("FAIL  The migrator login can reset a login's permissions")
            ->assertFailed();
    } finally {
        DB::connection('mysql_migrator')->statement('DROP USER IF EXISTS fe_check_nocreate');
    }
});
