<?php

namespace App\Security;

use App\Access\AccessContext;
use App\Audit\AuditLogger;
use App\Enums\Role;
use App\Mail\SecurityAlert;
use App\Models\Person;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails security alerts to the Owner (always) and to any extra addresses in
 * SECURITY_ALERT_EMAILS. If an alert can't be sent, that failure is itself
 * logged and audited, never silently dropped.
 */
class SecurityAlerts
{
    public function __construct(
        private readonly AccessContext $context,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, string>  $details  shown as a list in the email
     */
    public function send(string $subject, string $summary, array $details = []): void
    {
        $recipients = $this->recipients();

        if ($recipients === []) {
            Log::critical('Security alert could not be sent: no recipients configured', ['subject' => $subject]);
            $this->audit->record('security_alert.not_sent', after: ['subject' => $subject, 'reason' => 'no recipients']);

            return;
        }

        try {
            Mail::to($recipients)->send(new SecurityAlert($subject, $summary, $details));
        } catch (Throwable $e) {
            Log::critical('Security alert email failed', ['subject' => $subject, 'error' => $e->getMessage()]);
            $this->audit->record('security_alert.not_sent', after: ['subject' => $subject, 'reason' => 'email failed']);
        }
    }

    /** @return list<string> */
    public function recipients(): array
    {
        $owner = $this->context->runAsSystem(fn () => Person::query()
            ->where('role', Role::Owner->value)->where('is_break_glass', false)->value('email'));

        $extra = (array) config('finevents.security_alert_emails');

        return array_values(array_unique(array_filter([is_string($owner) ? $owner : null, ...$extra])));
    }
}
