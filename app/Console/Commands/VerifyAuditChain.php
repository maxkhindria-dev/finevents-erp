<?php

namespace App\Console\Commands;

use App\Audit\AuditChainVerifier;
use App\Security\SecurityAlerts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class VerifyAuditChain extends Command
{
    protected $signature = 'finevents:audit:verify';

    protected $description = 'Check that no audit log entry has been altered, removed or reordered';

    public function handle(AuditChainVerifier $verifier): int
    {
        $problem = $verifier->firstProblem();
        $count = DB::table('audit_events')->count();

        // Kept so the audit log viewer can show when the log was last checked.
        DB::table('audit_checks')->insert([
            'ran_at' => now(), 'intact' => $problem === null, 'entries_checked' => $count, 'problem' => $problem,
        ]);

        if ($problem === null) {
            $this->info("Audit log intact: {$count} entries checked.");

            return self::SUCCESS;
        }

        Log::critical('Audit log integrity check FAILED', ['problem' => $problem]);
        app(SecurityAlerts::class)->send('Audit log integrity check FAILED',
            'The nightly check found that the audit log may have been tampered with. Treat this as a security incident.',
            ['Problem' => $problem, 'Entries checked' => (string) $count]);
        $this->error("Audit log integrity check FAILED: {$problem}");

        return self::FAILURE;
    }
}
