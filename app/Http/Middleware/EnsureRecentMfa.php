<?php

namespace App\Http\Middleware;

use App\Auth\TwoFactor;
use App\Models\Person;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sensitive actions (role changes, permission grants, exports, offboarding,
 * finance syncs) need a second-factor check from the last few minutes.
 * Everyday sign-in is Google only (Google Workspace enforces 2-Step
 * Verification), so this is the only place the ERP asks for its own check.
 *
 * Owner and Super Admins use a passkey or security key; Admins an
 * authenticator app. Someone without one yet is asked to set it up first.
 * Routes list this AFTER their "can:" permission check, so people who may
 * not perform the action are refused without being asked for anything.
 *
 * Usage: ->middleware(['can:...', 'mfa.fresh']) or 'mfa.fresh:5' for 5 minutes.
 */
class EnsureRecentMfa
{
    public function __construct(private readonly TwoFactor $twoFactor) {}

    public function handle(Request $request, Closure $next, ?string $minutes = null): Response
    {
        $limit = (int) ($minutes ?? config('finevents.mfa_fresh_minutes'));
        $verifiedAt = (int) $request->session()->get('mfa_verified_at', 0);

        if (now()->getTimestamp() - $verifiedAt <= $limit * 60) {
            return $next($request);
        }

        // A form submission is never replayed automatically: after the check,
        // the person returns to the page and presses the button again.
        $request->session()->put('url.intended', $request->isMethod('GET') ? $request->fullUrl() : url()->previous());

        $person = $request->user();
        abort_unless($person instanceof Person, 403);

        return redirect()->route($this->secondFactorRoute($person))
            ->with('status', 'For your security, please confirm it\'s you before continuing.');
    }

    private function secondFactorRoute(Person $person): string
    {
        if ($person->requiresPasskey()) {
            return $person->passkeys()->exists() ? 'passkeys.challenge' : 'passkeys.setup';
        }

        return $this->twoFactor->credentialFor($person) === null ? 'mfa.setup' : 'mfa.challenge';
    }
}
