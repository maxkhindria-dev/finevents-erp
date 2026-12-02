<?php

/*
| PERMISSION LAYER 3: what MySQL itself allows each login to do.
|
| Layout ("Option A", decided 2 Dec 2026, because Laravel Cloud only grants
| access per database): sensitive tables live in their own database. The app
| login has full rights on the main database only, the sensitive login on the
| sensitive database only, and triggers protect the audit log for every login.
|
| These tests connect as the real logins, so they only run when the databases
| have been prepared that way (FINEVENTS_PRIVILEGE_TESTS=1, done in CI):
|   php artisan migrate --database=mysql_migrator --force
| Every "refused" below is refused by MySQL, not by the app's own code.
*/

use App\Access\AccessContext;
use App\Audit\AuditChainVerifier;
use App\Audit\AuditLogger;
use App\Database\SensitiveDatabase;
use App\Models\Entity;
use App\Models\Project;
use App\Models\ProjectFinancial;
use Database\Factories\EntityFactory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    if (! getenv('FINEVENTS_PRIVILEGE_TESTS') || DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Needs MySQL with real app/sensitive/migrator logins (runs in CI).');
    }

    config(['finevents.sensitive_connection' => 'mysql_sensitive']);
});

function refusedByMysql(callable $attempt, string $because = 'denied'): void
{
    expect($attempt)->toThrow(QueryException::class, $because);
}

function q(string $name): string
{
    return '`'.str_replace('`', '``', $name).'`';
}

// --- The app login and the audit log ------------------------------------------

it('lets the app login add audit entries and seal them', function () {
    app(AuditLogger::class)->record('privilege_test.ran');

    expect(DB::table('audit_events')->where('action', 'privilege_test.ran')->exists())->toBeTrue()
        ->and(app(AuditChainVerifier::class)->firstProblem())->toBeNull();
});

it('refuses the app login any change to existing audit entries or their bookkeeping', function (string $sql, string $because) {
    // Something to protect in every table (adding is allowed; these tests don't roll back).
    app(AuditLogger::class)->record('privilege_test.ran');
    DB::table('audit_archives')->insert([
        'from_seq' => 1, 'to_seq' => (int) DB::table('audit_archives')->max('to_seq') + 1, 'last_hash' => str_repeat('a', 64),
        'disk' => 'test', 'path' => 'test', 'file_sha256' => str_repeat('b', 64),
    ]);

    refusedByMysql(fn () => DB::statement($sql), $because);
})->with([
    'edit an entry' => ["UPDATE audit_events SET action = 'nothing.happened'", 'append-only'],
    'delete entries' => ['DELETE FROM audit_events', 'append-only'],
    'wind the seal back to hide entries' => ['UPDATE audit_chain SET last_seq = 0', 'protected'],
    'delete the seal' => ['DELETE FROM audit_chain', 'protected'],
    'rewrite an archive record' => ["UPDATE audit_archives SET path = 'x'", 'protected'],
    'delete archive records' => ['DELETE FROM audit_archives', 'protected'],
]);

// --- Sensitive data ------------------------------------------------------------

it('keeps sensitive tables in their own database, out of the main one', function () {
    $sensitiveDb = DB::connection('mysql_sensitive')->getDatabaseName();

    expect($sensitiveDb)->not->toBe(DB::connection()->getDatabaseName());
    foreach (SensitiveDatabase::TABLES as $table) {
        expect(DB::connection('mysql_migrator')->getSchemaBuilder()->hasTable($table))->toBeFalse("{$table} must not be in the main database");
    }
});

it('refuses the app login any access to the sensitive database', function (string $sql) {
    $db = q(DB::connection('mysql_sensitive')->getDatabaseName());
    refusedByMysql(fn () => DB::statement(str_replace('{sensitive}', $db, $sql)));
})->with([
    'read budgets' => ['SELECT * FROM {sensitive}.project_financials'],
    'change budgets' => ["UPDATE {sensitive}.project_financials SET budget = 'x'"],
    'add a table there' => ['CREATE TABLE {sensitive}.sneaky (id INT)'],
]);

it('refuses the sensitive login any access to the main database', function (string $sql) {
    $db = q(DB::connection()->getDatabaseName());
    refusedByMysql(fn () => DB::connection('mysql_sensitive')->statement(str_replace('{main}', $db, $sql)));
})->with([
    'read people' => ['SELECT * FROM {main}.people'],
    'read clients' => ['SELECT * FROM {main}.clients'],
    'read the audit log' => ['SELECT * FROM {main}.audit_events'],
    'write the audit log' => ["INSERT INTO {main}.audit_events (seq, occurred_at, actor_type, action, prev_hash, hash) VALUES (999999, 'x', 'system', 'x', 'x', 'x')"],
    'change projects' => ["UPDATE {main}.projects SET name = 'x'"],
]);

it('stores and reads a budget end to end through the two logins', function () {
    $financial = app(AccessContext::class)->runAsSystem(function () {
        $entity = Entity::query()->firstOrCreate(['code' => 'FR'], EntityFactory::ENTITIES['FR']);
        // These tests don't roll back, so pick a project code not used by an earlier run.
        $code = sprintf('FR-2099-%03d', DB::table('projects')->count() + 1);
        $project = Project::factory()->in($entity)->create(['code' => $code]);   // app login, main database

        return ProjectFinancial::factory()->create(['project_id' => $project->id, 'budget' => '42000']); // sensitive login and database
    });

    $reloaded = app(AccessContext::class)->runAsSystem(fn () => ProjectFinancial::query()->find($financial->id));

    expect($financial->getConnectionName())->toBe('mysql_sensitive')
        ->and($reloaded?->budget)->toBe('42000');
});
