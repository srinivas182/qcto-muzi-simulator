<?php

declare(strict_types=1);

namespace Tests\Support;

use OpenSSLAsymmetricKey;

/**
 * A software passkey for tests (SEC-1c): makes a P-256 key, answers WebAuthn "create" and "get" like a phone would,
 * with a tiny CBOR encoder. Base64url in and out, as the browser sends it.
 */
final class SoftAuthenticator
{
    public readonly string $credentialId;

    private OpenSSLAsymmetricKey $key;

    private int $counter = 0;

    public function __construct(private readonly string $origin, private readonly string $rpId)
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        assert($key instanceof OpenSSLAsymmetricKey);
        $this->key = $key;
        $this->credentialId = random_bytes(32);
    }

    public static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function unb64(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/').str_repeat('=', (4 - strlen($text) % 4) % 4), true);
    }

    /** @return array{client_data_json: string, attestation_object: string} */
    public function create(string $challengeB64): array
    {
        $clientData = json_encode(['type' => 'webauthn.create', 'challenge' => $challengeB64, 'origin' => $this->origin, 'crossOrigin' => false], JSON_UNESCAPED_SLASHES);
        $details = openssl_pkey_get_details($this->key);
        // OpenSSL drops leading zero bytes; a real authenticator always sends 32-byte coordinates (this was the flaky CI test).
        $cose = self::map([[1, 2], [3, -7], [-1, 1], [-2, self::bytes(str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT))], [-3, self::bytes(str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT))]]);
        $authData = hash('sha256', $this->rpId, true).chr(0x45).pack('N', $this->counter)
            .str_repeat("\0", 16).pack('n', strlen($this->credentialId)).$this->credentialId.$cose;
        $attestation = self::map([[self::text('fmt'), self::text('none')], [self::text('attStmt'), self::map([])], [self::text('authData'), self::bytes($authData)]]);

        return ['client_data_json' => self::b64((string) $clientData), 'attestation_object' => self::b64($attestation)];
    }

    /** @return array{id: string, client_data_json: string, authenticator_data: string, signature: string} */
    public function get(string $challengeB64): array
    {
        $this->counter++;
        $clientData = (string) json_encode(['type' => 'webauthn.get', 'challenge' => $challengeB64, 'origin' => $this->origin, 'crossOrigin' => false], JSON_UNESCAPED_SLASHES);
        $authData = hash('sha256', $this->rpId, true).chr(0x05).pack('N', $this->counter);
        openssl_sign($authData.hash('sha256', $clientData, true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        return ['id' => self::b64($this->credentialId), 'client_data_json' => self::b64($clientData), 'authenticator_data' => self::b64($authData), 'signature' => self::b64($signature)];
    }

    // ---- minimal CBOR ----
    private static function head(int $major, int $len): string
    {
        $m = $major << 5;

        return match (true) {
            $len < 24 => chr($m | $len),
            $len < 256 => chr($m | 24).chr($len),
            $len < 65536 => chr($m | 25).pack('n', $len),
            default => chr($m | 26).pack('N', $len),
        };
    }

    private static function int(int $v): string
    {
        return $v >= 0 ? self::head(0, $v) : self::head(1, -1 - $v);
    }

    private static function bytes(string $b): string
    {
        return self::head(2, strlen($b)).$b;
    }

    private static function text(string $t): string
    {
        return self::head(3, strlen($t)).$t;
    }

    /** @param list<array{0: int|string, 1: int|string}> $pairs encoded values, or ints */
    private static function map(array $pairs): string
    {
        $out = self::head(5, count($pairs));
        foreach ($pairs as [$k, $v]) {
            $out .= (is_int($k) ? self::int($k) : $k).(is_int($v) ? self::int($v) : $v);
        }

        return $out;
    }
}
