<?php

namespace App\Console\Commands;

use App\Database\SensitiveDatabase;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Proves permission layer 3 is in place on a hosted environment. Runs as the
 * second deploy command, after migrations, on every deployment:
 *
 *   php artisan migrate --database=mysql_migrator --force
 *   php artisan finevents:db:check
 *
 * Layer 3 on Laravel Cloud ("Option A", decided 2 Dec 2026): sensitive tables
 * live in their own database. The app's login can't reach it, the sensitive
 * login can reach nothing else, and triggers protect the audit log. Each
 * check is tried for real; a failure stops the deployment before it goes live.
 * It only reads: nothing is created or changed.
 */
class CheckDatabaseHosting extends Command
{
    protected $signature = 'finevents:db:check
        {--connection=mysql_migrator : A login that can see both databases (used to list tables and triggers)}';

    protected $description = 'Check that the hosted databases enforce the FinEvents permission layout';

    /** Triggers that protect the audit log, for every login. */
    public const AUDIT_TRIGGERS = [
        'audit_events_no_update', 'audit_events_no_delete',
        'audit_chain_forward_only', 'audit_chain_no_delete',
        'audit_archives_no_update', 'audit_archives_no_delete',
    ];

    private bool $allPassed = true;

    public function handle(): int
    {
        $inspector = (string) $this->option('connection');

        if (DB::connection($inspector)->getDriverName() !== 'mysql') {
            $this->error("The {$inspector} connection is not MySQL. This check is for the hosted MySQL databases.");

            return self::FAILURE;
        }

        $sensitive = SensitiveDatabase::connection();
        if ($sensitive === null) {
            $this->error('DB_SENSITIVE_CONNECTION is not set, so sensitive tables would share the main database. Set it to mysql_sensitive.');

            return self::FAILURE;
        }

        $main = DB::connection('mysql')->getDatabaseName();
        $sensitiveDb = DB::connection($sensitive)->getDatabaseName();

        $this->line("Main database: {$main}");
        $this->line("Sensitive database: {$sensitiveDb}");
        $this->newLine();

        $this->check('The app login connects', fn () => $this->whoAmI('mysql'),
            'Set DB_USERNAME and DB_PASSWORD to the app login (fe_app).');
        $this->check('The sensitive login connects', fn () => $this->whoAmI($sensitive),
            'Set DB_SENSITIVE_USERNAME and DB_SENSITIVE_PASSWORD to the sensitive login (fe_sensitive).');
        $this->check('Sensitive tables are in their own database, and only there', fn () => $this->sensitiveTablesSeparate($inspector, $main, $sensitiveDb),
            'Create a separate database for sensitive tables, set DB_SENSITIVE_DATABASE to it, and run the migrations again.');
        $this->check("The app login can't read the sensitive database", fn () => $this->refused('mysql', $sensitiveDb, SensitiveDatabase::TABLES[0]),
            "In the hosting dashboard, limit the app login's access to the main database only.");
        $this->check("The sensitive login can't read the main database", fn () => $this->refused($sensitive, $main, 'people'),
            "In the hosting dashboard, limit the sensitive login's access to the sensitive database only.");
        $this->check('Triggers protect the audit log', fn () => $this->auditTriggers($inspector, $main),
            'Run the migrations again as the migrator. Creating triggers needs log_bin_trust_function_creators = 1.');

        $this->newLine();

        if ($this->allPassed) {
            $this->info('All checks passed: the databases enforce the FinEvents permission layout.');

            return self::SUCCESS;
        }

        $this->error('Some checks failed. This deployment must not go live (see docs/deployment-checklist.md).');

        return self::FAILURE;
    }

    /** @param callable(): string $attempt */
    private function check(string $label, callable $attempt, string $fix): void
    {
        try {
            $detail = $attempt();
            $this->line("<info>PASS</info>  {$label}".($detail !== '' ? " ({$detail})" : ''));
        } catch (Throwable $e) {
            $this->allPassed = false;
            $this->line("<error>FAIL</error>  {$label}");
            $this->line('      Why: '.$this->firstLine($e->getMessage()));
            $this->line("      Fix: {$fix}");
        }
    }

    private function whoAmI(string $connection): string
    {
        DB::purge($connection);

        return 'as '.(string) DB::connection($connection)->scalar('SELECT CURRENT_USER()');
    }

    private function sensitiveTablesSeparate(string $inspector, string $main, string $sensitiveDb): string
    {
        if ($main === $sensitiveDb) {
            throw new RuntimeException("the sensitive database is the main database ({$main})");
        }

        foreach (SensitiveDatabase::TABLES as $table) {
            if (! $this->tableExists($inspector, $sensitiveDb, $table)) {
                throw new RuntimeException("{$table} is missing from {$sensitiveDb}");
            }
            if ($this->tableExists($inspector, $main, $table)) {
                throw new RuntimeException("{$table} also exists in the main database {$main}");
            }
        }

        return count(SensitiveDatabase::TABLES).' sensitive table(s)';
    }

    /** Passes only if MySQL refuses this login access to the other database. */
    private function refused(string $connection, string $database, string $table): string
    {
        $q = fn (string $name) => '`'.str_replace('`', '``', $name).'`';

        try {
            DB::connection($connection)->select("SELECT 1 FROM {$q($database)}.{$q($table)} LIMIT 1");
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'denied')) {
                return 'refused by MySQL';
            }

            throw $e;
        }

        throw new RuntimeException("it could read {$database}.{$table}");
    }

    private function auditTriggers(string $inspector, string $main): string
    {
        $present = DB::connection($inspector)
            ->table('information_schema.TRIGGERS')
            ->where('TRIGGER_SCHEMA', $main)
            ->pluck('TRIGGER_NAME')
            ->map(fn ($name) => strtolower((string) $name))
            ->all();

        $missing = array_diff(self::AUDIT_TRIGGERS, $present);
        if ($missing !== []) {
            throw new RuntimeException('missing: '.implode(', ', $missing));
        }

        return count(self::AUDIT_TRIGGERS).' triggers';
    }

    private function tableExists(string $inspector, string $database, string $table): bool
    {
        return DB::connection($inspector)
            ->table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', $database)
            ->where('TABLE_NAME', $table)
            ->exists();
    }

    private function firstLine(string $message): string
    {
        return strtok($message, "\n") ?: $message;
    }
}
