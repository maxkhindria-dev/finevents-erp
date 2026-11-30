<?php

namespace App\Auth;

use App\Access\AccessContext;
use App\Audit\AuditLogger;
use App\Models\BreakGlassCredential;
use App\Models\Entity;
use App\Models\Person;
use App\Security\SecurityAlerts;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * The sealed break-glass account (CLAUDE.md §2 and §5.1): emergency access
 * when Google sign-in is unavailable or the Owner's account is locked.
 *
 *  - Two factors, both kept offline in a sealed envelope: a long passphrase
 *    and an authenticator secret. Not a Google account.
 *  - Every attempt, successful or not, is audited and emailed to the Owner.
 *  - Sessions last at most one hour.
 */
class BreakGlass
{
    /** Letters and digits that can't be confused when read off paper (no 0/O, 1/l/I). */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly AccessContext $context,
        private readonly TwoFactor $twoFactor,
        private readonly AuditLogger $audit,
        private readonly SecurityAlerts $alerts,
    ) {}

    public function account(): ?Person
    {
        return $this->context->runAsSystem(fn () => Person::query()->where('is_break_glass', true)->first());
    }

    /**
     * Creates the account if needed and issues new credentials, replacing any
     * old ones. The returned values are shown once, to be printed and sealed.
     *
     * @return array{passphrase: string, secret: string, otpauth: string, rotated: bool}
     */
    public function issueCredentials(Entity $entity): array
    {
        $person = $this->account();
        $rotated = $person !== null;

        if ($person === null) {
            $person = $this->context->runAsSystem(function () use ($entity) {
                $account = new Person;
                $account->forceFill([
                    'email' => 'break-glass@finevents.invalid',  // never a real mailbox or Google account
                    'full_name' => 'Break-glass account',
                    'primary_entity_id' => $entity->id,
                    'role' => 'owner',
                    'is_break_glass' => true,
                ])->save();

                return $account;
            });
        }

        $passphrase = $this->newPassphrase();
        $secret = $this->twoFactor->newSecret();

        $this->context->runAsSystem(function () use ($person, $passphrase): void {
            $credential = BreakGlassCredential::query()->where('person_id', $person->id)->first() ?? new BreakGlassCredential;
            $credential->forceFill([
                'person_id' => $person->id,
                'passphrase_hash' => Hash::make($passphrase),
                'rotated_at' => now(),
            ])->save();
        });

        $this->twoFactor->enrolSealed($person, $secret);

        $action = $rotated ? 'break_glass.credentials_rotated' : 'break_glass.credentials_created';
        $this->audit->record($action, 'person', $person->id, $person->primary_entity_id);
        $this->alerts->send(
            $rotated ? 'Break-glass credentials were replaced' : 'Break-glass account was set up',
            'New break-glass credentials were issued. Any previously sealed envelope no longer works.',
        );

        return [
            'passphrase' => $passphrase,
            'secret' => $secret,
            'otpauth' => 'otpauth://totp/'.rawurlencode('FinEvents ERP:break-glass').'?secret='.$secret.'&issuer='.rawurlencode('FinEvents ERP'),
            'rotated' => $rotated,
        ];
    }

    /**
     * Checks an emergency sign-in. The code is only checked when the
     * passphrase is right, so the code check can't be probed on its own.
     */
    public function attempt(string $passphrase, string $code, ?string $ip, ?string $userAgent): ?Person
    {
        $person = $this->account();
        $credential = $person === null ? null : $this->context->runAsSystem(
            fn () => BreakGlassCredential::query()->where('person_id', $person->id)->first()
        );

        $succeeded = $person !== null
            && $credential !== null
            && $person->isActive()
            && Hash::check($this->normalisePassphrase($passphrase), $credential->passphrase_hash)
            && $this->twoFactor->verify($person, $code) === 'totp';

        $details = [
            'Result' => $succeeded ? 'SIGNED IN' : 'refused',
            'Time (UTC)' => now('UTC')->format('Y-m-d H:i:s'),
            'IP address' => (string) $ip,
            'Browser' => mb_substr((string) $userAgent, 0, 160),
        ];

        $this->audit->record(
            $succeeded ? 'break_glass.signed_in' : 'break_glass.sign_in_refused',
            'person', $person?->id, $person?->primary_entity_id,
            after: ['ip' => (string) $ip],
        );

        $this->alerts->send(
            $succeeded ? 'Break-glass account USED' : 'Failed break-glass sign-in attempt',
            $succeeded
                ? 'Someone signed in with the sealed break-glass account. Every action in this session is in the audit log.'
                : 'Someone tried to sign in with the break-glass account and was refused.',
            $details,
        );

        if ($succeeded) {
            $this->context->runAsSystem(fn () => $credential->forceFill(['last_used_at' => now()])->save());

            return $person;
        }

        return null;
    }

    /** 30 characters from a 31-character alphabet (about 148 bits), in groups of 5. */
    private function newPassphrase(): string
    {
        $chars = '';
        for ($i = 0; $i < 30; $i++) {
            $chars .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return implode('-', str_split($chars, 5));
    }

    /** Accepts the passphrase typed with or without dashes/spaces, any case. */
    private function normalisePassphrase(string $typed): string
    {
        $clean = Str::upper((string) preg_replace('/[^A-Za-z0-9]/', '', $typed));

        return implode('-', str_split($clean, 5));
    }
}
