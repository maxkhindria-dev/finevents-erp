<?php

namespace App\Security;

use App\Audit\AuditLogger;
use App\Models\Person;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Watches for the warning signs the brief lists (CLAUDE.md §5.5) and emails
 * the Owner: sign-in from a new country, and repeated failed access.
 * Thresholds live in config/finevents.php (alert_thresholds). Each alert fires
 * once, when its threshold is reached, so a burst doesn't flood the inbox.
 */
class SecurityMonitor
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SecurityAlerts $alerts,
        private readonly CountryResolver $countries,
    ) {}

    /** After a successful Google sign-in. */
    public function signedIn(Person $person, Request $request): void
    {
        $country = $this->countries->resolve($request);

        if ($country === null) {
            return;
        }

        $known = DB::table('person_countries')->where('person_id', $person->id)->pluck('country')->all();

        if (in_array($country, $known, true)) {
            DB::table('person_countries')->where('person_id', $person->id)->where('country', $country)->update(['last_seen_at' => now()]);

            return;
        }

        DB::table('person_countries')->insert([
            'person_id' => $person->id, 'country' => $country, 'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);

        if ($known === []) {
            return; // first sign-in ever: nothing to compare with
        }

        $this->audit->record('security.new_country_sign_in', 'person', $person->id, $person->primary_entity_id,
            after: ['country' => $country, 'known' => $known]);
        $this->alerts->send('Sign-in from a new country',
            "{$person->full_name} signed in from {$country}, a country not seen before for this account (previously: ".implode(', ', $known).').',
            ['Person' => "{$person->full_name} ({$person->email})", 'IP address' => (string) $request->ip(), 'Time (UTC)' => now('UTC')->format('Y-m-d H:i:s')]);
    }

    public function secondFactorFailed(Person $person): void
    {
        $this->alertIfThresholdReached('mfa_failures', DB::table('audit_events')
            ->where('action', 'auth.mfa_failed')->where('target_id', $person->id),
            'Repeated failed two-step verification',
            "Several wrong codes or keys were used for {$person->full_name}'s account. If it wasn't them, their Google account may be compromised.");
    }

    public function signInRefused(Request $request): void
    {
        $ip = (string) $request->ip();

        $this->alertIfThresholdReached('sign_in_refusals', DB::table('audit_events')
            ->where('action', 'auth.sign_in_refused')->where('ip', $ip),
            'Repeated refused sign-ins',
            "Many sign-in attempts from {$ip} were refused (not invited, suspended or not a FinEvents account).");
    }

    /** A signed-in person was refused something (403). */
    public function accessDenied(Request $request): void
    {
        $person = $request->user();

        if (! $person instanceof Person) {
            return;
        }

        $this->audit->record('access.denied', 'person', $person->id, $person->primary_entity_id,
            after: ['method' => $request->method(), 'path' => '/'.ltrim($request->path(), '/')]);

        $this->alertIfThresholdReached('access_denied', DB::table('audit_events')
            ->where('action', 'access.denied')->where('target_id', $person->id),
            'Repeated attempts to reach restricted pages',
            "{$person->full_name} was refused access several times in a few minutes. It may be a mistake, or someone probing for data they shouldn't see.");
    }

    /**
     * @param  Builder  $events  the failures to count
     */
    private function alertIfThresholdReached(string $key, $events, string $subject, string $summary): void
    {
        $count = (int) config("finevents.alert_thresholds.{$key}.count");
        $minutes = (int) config("finevents.alert_thresholds.{$key}.minutes");

        $recent = $events->where('occurred_at', '>=', now('UTC')->subMinutes($minutes)->format('Y-m-d H:i:s.u'))->count();

        if ($recent === $count) { // exactly at the threshold: one alert per burst
            $this->alerts->send($subject, $summary, [
                'Failures' => "{$recent} in the last {$minutes} minutes",
                'Time (UTC)' => now('UTC')->format('Y-m-d H:i:s'),
            ]);
        }
    }
}
