<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Extra audit-log protection (decided 2 Dec 2026, "Option A"). Laravel Cloud
| gives the app's login full read-write rights on its database, so table-level
| permissions can no longer keep it away from the audit log's bookkeeping.
| Triggers, which apply to every login, do the job instead:
|
|  - audit_chain: the latest seal can only move forward. Winding it back (to
|    hide removed entries) or deleting it is refused.
|  - audit_archives: the record of each nightly copy can't be edited or deleted.
|
| audit_events itself was already protected (no UPDATE or DELETE, see
| 2026_11_27_000003). What triggers can't stop is a login with full rights
| dropping or emptying a whole table: that is caught by the nightly seal check
| and the write-once archive copy (docs/deployment-checklist.md).
*/
return new class extends Migration
{
    /** @var array<string, array{string, string, string|null}> name => [timing, table, condition] */
    private const TRIGGERS = [
        'audit_chain_forward_only' => ['BEFORE UPDATE', 'audit_chain', 'NEW.last_seq < OLD.last_seq OR NEW.id <> OLD.id'],
        'audit_chain_no_delete' => ['BEFORE DELETE', 'audit_chain', null],
        'audit_archives_no_update' => ['BEFORE UPDATE', 'audit_archives', null],
        'audit_archives_no_delete' => ['BEFORE DELETE', 'audit_archives', null],
    ];

    public function up(): void
    {
        foreach (self::TRIGGERS as $name => [$timing, $table, $condition]) {
            $message = "{$table} is protected";

            if (DB::getDriverName() === 'sqlite') {
                $when = $condition === null ? '' : " WHEN {$condition}";
                DB::unprepared("CREATE TRIGGER {$name} {$timing} ON {$table}{$when} BEGIN SELECT RAISE(ABORT, '{$message}'); END;");

                continue;
            }

            $signal = "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'";
            $body = $condition === null ? $signal : "IF {$condition} THEN {$signal}; END IF";
            DB::unprepared("CREATE TRIGGER {$name} {$timing} ON {$table} FOR EACH ROW ".($condition === null ? $body : "BEGIN {$body}; END"));
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TRIGGERS) as $name) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
        }
    }
};
