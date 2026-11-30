<?php

namespace App\Http\Controllers\Auth;

use App\Audit\AuditLogger;
use App\Auth\Passkeys;
use App\Http\Controllers\Controller;
use App\Models\Person;
use App\Security\SecurityMonitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Passkey / security key setup and sign-in (second factor for the Owner and
 * Super Admins). The browser talks to these endpoints with small JSON calls.
 */
class PasskeyController extends Controller
{
    public function __construct(
        private readonly Passkeys $passkeys,
        private readonly AuditLogger $audit,
    ) {}

    public function showSetup(Request $request): View|RedirectResponse
    {
        $person = $this->person($request);
        $keys = $this->passkeys->keysOf($person);

        // Adding another key to an account that has one needs a fresh check first.
        if ($keys !== [] && ! $this->recentlyVerified($request)) {
            return $this->challengeFirst($request);
        }

        return view('auth.passkey-setup', ['keys' => $keys]);
    }

    public function registrationOptions(Request $request): Response|RedirectResponse
    {
        $person = $this->person($request);

        if ($this->passkeys->keysOf($person) !== [] && ! $this->recentlyVerified($request)) {
            return $this->challengeFirst($request);
        }

        return $this->json($this->passkeys->creationOptions($person, $request->session()));
    }

    public function register(Request $request): JsonResponse
    {
        $request->validate(['credential' => ['required', 'string', 'max:20000'], 'name' => ['nullable', 'string', 'max:80']]);
        $person = $this->person($request);
        $firstKey = $this->passkeys->keysOf($person) === [];

        if (! $firstKey && ! $this->recentlyVerified($request)) {
            return response()->json(['ok' => false, 'message' => 'Please confirm it\'s you first.'], 403);
        }

        $passkey = $this->passkeys->register($person, $request->session(), (string) $request->input('credential'), (string) $request->input('name', ''));

        if ($passkey === null) {
            $this->audit->record('auth.passkey_failed', 'person', $person->id, $person->primary_entity_id, after: ['during' => 'registration']);

            return response()->json(['ok' => false, 'message' => 'That key could not be registered. Please try again.'], 422);
        }

        $this->audit->record('auth.passkey_registered', 'person', $person->id, $person->primary_entity_id, after: ['name' => $passkey->name]);

        if ($firstKey) {
            $this->markVerified($request);  // registering with PIN/biometric is itself a strong check
        }

        return response()->json(['ok' => true, 'redirect' => route('passkeys.setup')]);
    }

    public function showChallenge(Request $request): View|RedirectResponse
    {
        if ($this->passkeys->keysOf($this->person($request)) === []) {
            return redirect()->route('passkeys.setup');
        }

        return view('auth.passkey-challenge');
    }

    public function authenticationOptions(Request $request): Response
    {
        return $this->json($this->passkeys->requestOptions($this->person($request), $request->session()));
    }

    public function authenticate(Request $request): JsonResponse
    {
        $request->validate(['credential' => ['required', 'string', 'max:20000']]);
        $person = $this->person($request);

        if (! $this->passkeys->verify($person, $request->session(), (string) $request->input('credential'))) {
            $this->audit->record('auth.mfa_failed', 'person', $person->id, $person->primary_entity_id, after: ['method' => 'passkey']);
            app(SecurityMonitor::class)->secondFactorFailed($person);

            return response()->json(['ok' => false, 'message' => 'That key wasn\'t accepted. Please try again.'], 422);
        }

        $this->markVerified($request);
        $this->audit->record('auth.mfa_passed', 'person', $person->id, $person->primary_entity_id, after: ['method' => 'passkey']);

        return response()->json(['ok' => true, 'redirect' => redirect()->intended(route('home'))->getTargetUrl()]);
    }

    private function recentlyVerified(Request $request): bool
    {
        $verifiedAt = (int) $request->session()->get('mfa_verified_at', 0);

        return now()->getTimestamp() - $verifiedAt <= (int) config('finevents.mfa_fresh_minutes') * 60;
    }

    private function challengeFirst(Request $request): RedirectResponse
    {
        $request->session()->put('url.intended', route('passkeys.setup'));

        return redirect()->route('passkeys.challenge')->with('status', 'Please confirm it\'s you with your current key first.');
    }

    private function markVerified(Request $request): void
    {
        $request->session()->regenerate();
        $request->session()->put('mfa_verified_at', now()->getTimestamp());
    }

    private function json(string $json): Response
    {
        return response($json, 200, ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store']);
    }

    private function person(Request $request): Person
    {
        $person = $request->user();
        abort_unless($person instanceof Person && $person->requiresPasskey(), 403);

        return $person;
    }
}
