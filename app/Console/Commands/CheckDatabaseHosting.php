<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Checks that a hosted MySQL database can support permission layer 3, before
 * anything is migrated. Run it once on a new environment (as a deploy command,
 * or in the hosting console):
 *
 *   php artisan finevents:db:check
 *
 * It tries, for real, the five things layer 3 depends on and reports each one
 * in plain English. The only things it creates are a scratch table (with one
 * trigger) and a locked temporary login, both removed again straight away.
 * It never touches FinEvents data or the real logins' permissions.
 */
class CheckDatabaseHosting extends Command
{
    protected $signature = 'finevents:db:check
        {--connection=mysql_migrator : The login that runs migrations and grants}';

    protected $description = 'Check that the hosted MySQL database supports the three-login permission setup';

    private const SCRATCH_TABLE = '_finevents_hosting_check';

    private const SCRATCH_LOGIN = '_fe_hosting_check';

    private bool $allPassed = true;

    public function handle(): int
    {
        $migrator = (string) $this->option('connection');

        if (DB::connection($migrator)->getDriverName() !== 'mysql') {
            $this->error("The {$migrator} connection is not MySQL. This check is for the hosted MySQL database.");

            return self::FAILURE;
        }

        $this->facts($migrator);
        $this->newLine();

        $this->check('The app login connects', fn () => $this->whoAmI('mysql'),
            'Create the app login in the hosting dashboard and set DB_USERNAME / DB_PASSWORD to it.');
        $this->check('The sensitive login connects', fn () => $this->whoAmI('mysql_sensitive'),
            'Create the sensitive login in the hosting dashboard and set DB_SENSITIVE_USERNAME / DB_SENSITIVE_PASSWORD to it.');
        $this->check('The migrator login can create triggers (the audit log relies on them)', fn () => $this->tryTrigger($migrator),
            'The database needs log_bin_trust_function_creators = 1, or a migrator login allowed to create triggers.');
        $this->check('The migrator login can set table-by-table permissions', fn () => $this->tryGrant($migrator),
            'The migrator login needs the right to grant permissions (GRANT OPTION) on the app database.');
        $this->check("The migrator login can reset a login's permissions", fn () => $this->tryReset($migrator),
            'The migrator login needs the CREATE USER right, which finevents:db:privileges uses to clear old permissions.');

        $this->dropScratch($migrator);
        $this->newLine();

        if ($this->allPassed) {
            $this->info('All checks passed: this database supports the FinEvents permission setup.');

            return self::SUCCESS;
        }

        $this->error('Some checks failed. Do not migrate until they pass (see docs/deployment-checklist.md).');

        return self::FAILURE;
    }

    /** Background facts, shown so a failure can be diagnosed from the log alone. */
    private function facts(string $migrator): void
    {
        $db = DB::connection($migrator);
        $row = (array) $db->selectOne('SELECT VERSION() AS version, CURRENT_USER() AS login, @@log_bin AS log_bin, @@log_bin_trust_function_creators AS trust_creators');

        $this->line('MySQL version: '.$row['version']);
        $this->line('Migrator login: '.$row['login']);
        $this->line('Binary log on: '.($row['log_bin'] ? 'yes' : 'no'));
        $this->line('log_bin_trust_function_creators: '.$row['trust_creators']);
        $this->line('Migrator permissions:');

        foreach ($db->select('SHOW GRANTS FOR CURRENT_USER()') as $grant) {
            $this->line('  '.array_values((array) $grant)[0]);
        }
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

    private function tryTrigger(string $migrator): string
    {
        $db = DB::connection($migrator);
        $this->dropScratch($migrator);
        $db->statement('CREATE TABLE `'.self::SCRATCH_TABLE.'` (id INT PRIMARY KEY)');
        $db->unprepared('CREATE TRIGGER `'.self::SCRATCH_TABLE.'_no_update` BEFORE UPDATE ON `'.self::SCRATCH_TABLE.'` '
            ."FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'hosting check'");

        return '';
    }

    private function tryGrant(string $migrator): string
    {
        $db = DB::connection($migrator);
        $app = (string) DB::connection('mysql')->scalar('SELECT CURRENT_USER()');
        $at = (int) strrpos($app, '@');
        [$user, $host] = [substr($app, 0, $at), substr($app, $at + 1)];
        $account = $this->quoteString($user).'@'.$this->quoteString($host);
        $table = '`'.str_replace('`', '``', $db->getDatabaseName()).'`.`'.self::SCRATCH_TABLE.'`';

        if (! $db->getSchemaBuilder()->hasTable(self::SCRATCH_TABLE)) {
            $db->statement('CREATE TABLE `'.self::SCRATCH_TABLE.'` (id INT PRIMARY KEY)');
        }

        $db->statement("GRANT SELECT ON {$table} TO {$account}");
        $db->statement("REVOKE SELECT ON {$table} FROM {$account}");

        return 'tried on the app login';
    }

    /** finevents:db:privileges starts with REVOKE ALL ... FROM, which needs CREATE USER. Tried on a throwaway login. */
    private function tryReset(string $migrator): string
    {
        $db = DB::connection($migrator);
        $account = $this->quoteString(self::SCRATCH_LOGIN).'@'.$this->quoteString((string) config('finevents.db_account_host', '%'));

        $db->statement("DROP USER IF EXISTS {$account}");
        $db->statement("CREATE USER {$account} IDENTIFIED BY ".$this->quoteString(bin2hex(random_bytes(16))).' ACCOUNT LOCK');

        try {
            $db->statement("REVOKE ALL PRIVILEGES, GRANT OPTION FROM {$account}");
        } finally {
            $db->statement("DROP USER IF EXISTS {$account}");
        }

        return 'tried on a temporary, locked login';
    }

    private function dropScratch(string $migrator): void
    {
        try {
            DB::connection($migrator)->statement('DROP TABLE IF EXISTS `'.self::SCRATCH_TABLE.'`');
        } catch (Throwable) {
            // Nothing was created, or the login can't drop tables: either way, nothing to clean.
        }
    }

    private function quoteString(string $value): string
    {
        return "'".str_replace("'", "''", $value)."'";
    }

    private function firstLine(string $message): string
    {
        return strtok($message, "\n") ?: $message;
    }
}
