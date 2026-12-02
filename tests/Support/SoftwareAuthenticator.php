<?php

namespace Tests\Support;

use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * A pretend passkey / security key for tests. It holds a real P-256 key pair
 * and produces exactly the data a browser sends after a phone, laptop or
 * YubiKey has been used, so the tests exercise the real verification code
 * (challenge, origin, user verification, signature, counter) end to end.
 *
 * Options let a test simulate attacks: a different website, no PIN/fingerprint,
 * a replayed (old) counter, or a challenge that was never issued.
 */
final class SoftwareAuthenticator
{
    public string $credentialId;

    private OpenSSLAsymmetricKey $key;

    private int $counter = 0;

    public function __construct(private readonly string $rpId = 'localhost', private readonly string $origin = 'http://localhost')
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);

        if ($key === false) {
            throw new RuntimeException('Could not create a test key.');
        }

        $this->key = $key;
        $this->credentialId = random_bytes(16);
    }

    /**
     * Answer to a "create a passkey" prompt.
     *
     * @param  array{origin?: string, uv?: bool}  $tweaks
     */
    public function register(string $optionsJson, array $tweaks = []): string
    {
        $options = json_decode($optionsJson, true, flags: JSON_THROW_ON_ERROR);
        $clientData = $this->clientData('webauthn.create', $options['challenge'], $tweaks['origin'] ?? $this->origin);

        $ec = openssl_pkey_get_details($this->key)['ec'];
        // Coordinates are always 32 bytes; OpenSSL drops leading zero bytes
        // (about 1 key in 128), which would make registration fail by chance.
        $x = str_pad($ec['x'], 32, "\0", STR_PAD_LEFT);
        $y = str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
        $cosePublicKey = self::cbor([1 => 2, 3 => -7, -1 => 1, -2 => new CborBytes($x), -3 => new CborBytes($y)]);

        $authData = hash('sha256', $this->rpId, true)
            .chr(0x01 | (($tweaks['uv'] ?? true) ? 0x04 : 0) | 0x40)   // user present, verified, key attached
            .pack('N', $this->counter)
            .str_repeat("\0", 16)                                       // AAGUID (none)
            .pack('n', strlen($this->credentialId)).$this->credentialId
            .$cosePublicKey;

        $attestationObject = self::cbor(['fmt' => 'none', 'attStmt' => [], 'authData' => new CborBytes($authData)]);

        return json_encode([
            'id' => self::b64u($this->credentialId),
            'rawId' => self::b64u($this->credentialId),
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => self::b64u($clientData),
                'attestationObject' => self::b64u($attestationObject),
                'transports' => ['usb'],
            ],
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * Answer to a "use your passkey" prompt: signs the challenge.
     *
     * @param  array{origin?: string, uv?: bool, counter?: int, challenge?: string}  $tweaks
     */
    public function sign(string $optionsJson, array $tweaks = []): string
    {
        $options = json_decode($optionsJson, true, flags: JSON_THROW_ON_ERROR);
        $this->counter = $tweaks['counter'] ?? $this->counter + 1;

        $clientData = $this->clientData('webauthn.get', $tweaks['challenge'] ?? $options['challenge'], $tweaks['origin'] ?? $this->origin);
        $authData = hash('sha256', $this->rpId, true)
            .chr(0x01 | (($tweaks['uv'] ?? true) ? 0x04 : 0))
            .pack('N', $this->counter);

        openssl_sign($authData.hash('sha256', $clientData, true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        return json_encode([
            'id' => self::b64u($this->credentialId),
            'rawId' => self::b64u($this->credentialId),
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => self::b64u($clientData),
                'authenticatorData' => self::b64u($authData),
                'signature' => self::b64u($signature),
            ],
        ], JSON_THROW_ON_ERROR);
    }

    private function clientData(string $type, string $challenge, string $origin): string
    {
        return json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $origin, 'crossOrigin' => false], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function b64u(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    /** Minimal CBOR encoder (RFC 8949) for the few shapes WebAuthn needs. */
    private static function cbor(mixed $value): string
    {
        return match (true) {
            $value instanceof CborBytes => self::cborHead(2, strlen($value->bytes)).$value->bytes,
            is_int($value) && $value >= 0 => self::cborHead(0, $value),
            is_int($value) => self::cborHead(1, -1 - $value),
            is_string($value) => self::cborHead(3, strlen($value)).$value,
            is_array($value) && $value === [] => self::cborHead(5, 0),
            is_array($value) => self::cborHead(5, count($value)).implode('', array_map(
                fn ($k, $v) => self::cbor($k).self::cbor($v), array_keys($value), $value
            )),
            default => throw new RuntimeException('Unsupported CBOR value'),
        };
    }

    private static function cborHead(int $major, int $length): string
    {
        $type = $major << 5;

        return match (true) {
            $length < 24 => chr($type | $length),
            $length < 0x100 => chr($type | 24).chr($length),
            $length < 0x10000 => chr($type | 25).pack('n', $length),
            default => chr($type | 26).pack('N', $length),
        };
    }
}

/** Marks a string as raw bytes (CBOR major type 2) rather than text. */
final class CborBytes
{
    public function __construct(public readonly string $bytes) {}
}
