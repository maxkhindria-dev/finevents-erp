<?php

namespace App\Auth;

use App\Access\AccessContext;
use App\Models\Passkey;
use App\Models\Person;
use Illuminate\Contracts\Session\Session;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;
use Webauthn\TrustPath\EmptyTrustPath;

/**
 * Passkeys and hardware security keys (WebAuthn), required for the Owner and
 * Super Admins. The library checks, among other things: the challenge we
 * issued, that the response comes from our own web address, that the person
 * confirmed with a PIN, fingerprint or face ("user verification"), the
 * signature, and that the key's use counter never goes backwards (a sign of
 * a cloned key).
 */
class Passkeys
{
    private const CREATION_KEY = 'passkey.creation_options';

    private const REQUEST_KEY = 'passkey.request_options';

    private const TIMEOUT_MS = 120_000;

    private ?SerializerInterface $serializer = null;

    public function __construct(private readonly AccessContext $context) {}

    // --- Registering a new key -------------------------------------------------

    /** Options for the browser's "create a passkey" prompt, as JSON. */
    public function creationOptions(Person $person, Session $session): string
    {
        $existing = array_map(
            fn (Passkey $key) => PublicKeyCredentialDescriptor::create('public-key', self::base64UrlDecode($key->credential_id)),
            $this->keysOf($person),
        );

        $options = PublicKeyCredentialCreationOptions::create(
            rp: PublicKeyCredentialRpEntity::create((string) config('finevents.passkeys.rp_name'), (string) config('finevents.passkeys.rp_id')),
            user: PublicKeyCredentialUserEntity::create($person->email, $this->userHandle($person), $person->full_name),
            challenge: random_bytes(32),
            pubKeyCredParams: [
                PublicKeyCredentialParameters::createPk(-7),   // ES256
                PublicKeyCredentialParameters::createPk(-257), // RS256 (some Windows Hello keys)
            ],
            authenticatorSelection: AuthenticatorSelectionCriteria::create(
                userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
                residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_PREFERRED,
            ),
            attestation: PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            excludeCredentials: $existing,   // the same key can't be registered twice
            timeout: self::TIMEOUT_MS,
        );

        $json = $this->toJson($options);
        $session->put(self::CREATION_KEY, $json);

        return $json;
    }

    /** Checks the browser's answer and saves the new key. Returns null if it fails any check. */
    public function register(Person $person, Session $session, string $credentialJson, string $name): ?Passkey
    {
        $optionsJson = $session->pull(self::CREATION_KEY); // each challenge is usable once

        if (! is_string($optionsJson)) {
            return null;
        }

        try {
            $options = $this->serializer()->deserialize($optionsJson, PublicKeyCredentialCreationOptions::class, 'json');
            $credential = $this->serializer()->deserialize($credentialJson, PublicKeyCredential::class, 'json');

            if (! $credential->response instanceof AuthenticatorAttestationResponse) {
                return null;
            }

            $record = AuthenticatorAttestationResponseValidator::create($this->ceremonies()->creationCeremony())
                ->check($credential->response, $options, (string) config('finevents.passkeys.rp_id'));
        } catch (Throwable) {
            return null;
        }

        return $this->context->runAs($person, function () use ($person, $record, $name) {
            $passkey = new Passkey;
            $passkey->forceFill([
                'person_id' => $person->id,
                'name' => mb_substr(trim($name) !== '' ? trim($name) : 'Security key', 0, 80),
                'credential_id' => self::base64UrlEncode($record->publicKeyCredentialId),
                'public_key' => base64_encode($record->credentialPublicKey),
                'user_handle' => $record->userHandle,
                'counter' => $record->counter,
                'transports' => $record->transports,
                'aaguid' => $record->aaguid->toRfc4122(),
                'backup_eligible' => $record->backupEligible,
            ])->save();

            return $passkey;
        });
    }

    // --- Signing in with a key ---------------------------------------------

    /** Options for the browser's "use your passkey" prompt, as JSON. */
    public function requestOptions(Person $person, Session $session): string
    {
        $options = PublicKeyCredentialRequestOptions::create(
            challenge: random_bytes(32),
            rpId: (string) config('finevents.passkeys.rp_id'),
            allowCredentials: array_map(
                fn (Passkey $key) => PublicKeyCredentialDescriptor::create('public-key', self::base64UrlDecode($key->credential_id), $key->transports ?? []),
                $this->keysOf($person),
            ),
            userVerification: PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            timeout: self::TIMEOUT_MS,
        );

        $json = $this->toJson($options);
        $session->put(self::REQUEST_KEY, $json);

        return $json;
    }

    /** Checks a signed challenge against one of the person's own keys. */
    public function verify(Person $person, Session $session, string $credentialJson): bool
    {
        $optionsJson = $session->pull(self::REQUEST_KEY); // each challenge is usable once

        if (! is_string($optionsJson)) {
            return false;
        }

        try {
            $options = $this->serializer()->deserialize($optionsJson, PublicKeyCredentialRequestOptions::class, 'json');
            $credential = $this->serializer()->deserialize($credentialJson, PublicKeyCredential::class, 'json');

            if (! $credential->response instanceof AuthenticatorAssertionResponse) {
                return false;
            }

            $passkey = collect($this->keysOf($person))
                ->first(fn (Passkey $key) => hash_equals($key->credential_id, self::base64UrlEncode($credential->rawId)));

            if ($passkey === null) {
                return false; // not one of this person's keys
            }

            $record = AuthenticatorAssertionResponseValidator::create($this->ceremonies()->requestCeremony())->check(
                $this->recordFor($passkey),
                $credential->response,
                $options,
                (string) config('finevents.passkeys.rp_id'),
                $passkey->user_handle,
            );
        } catch (Throwable) {
            return false;
        }

        $this->context->runAs($person, fn () => $passkey->forceFill([
            'counter' => $record->counter,
            'last_used_at' => now(),
        ])->save());

        return true;
    }

    /** @return list<Passkey> */
    public function keysOf(Person $person): array
    {
        return array_values($this->context->runAs($person, fn () => Passkey::query()->where('person_id', $person->id)->get()->all()));
    }

    // --- Helpers ------------------------------------------------------------

    private function ceremonies(): CeremonyStepManagerFactory
    {
        $factory = new CeremonyStepManagerFactory;
        $factory->setAllowedOrigins([(string) config('finevents.passkeys.origin')]);

        return $factory;
    }

    private function recordFor(Passkey $passkey): CredentialRecord
    {
        return CredentialRecord::create(
            publicKeyCredentialId: self::base64UrlDecode($passkey->credential_id),
            type: 'public-key',
            transports: $passkey->transports ?? [],
            attestationType: 'none',
            trustPath: EmptyTrustPath::create(),
            aaguid: Uuid::fromString($passkey->aaguid ?? '00000000-0000-0000-0000-000000000000'),
            credentialPublicKey: (string) base64_decode($passkey->public_key, true),
            userHandle: $passkey->user_handle,
            counter: $passkey->counter,
            backupEligible: $passkey->backup_eligible,
        );
    }

    /** A stable, non-personal ID for the person inside the authenticator. */
    private function userHandle(Person $person): string
    {
        return 'fe-person-'.$person->id;
    }

    private function toJson(object $options): string
    {
        return $this->serializer()->serialize($options, 'json', [AbstractObjectNormalizer::SKIP_NULL_VALUES => true]);
    }

    private function serializer(): SerializerInterface
    {
        return $this->serializer ??= (new WebauthnSerializerFactory(
            AttestationStatementSupportManager::create([NoneAttestationStatementSupport::create()])
        ))->create();
    }

    public static function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'), true);
    }
}
