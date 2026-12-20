<?php

declare(strict_types=1);

namespace App\Attendance;

use Illuminate\Validation\ValidationException;

/**
 * 5c-4: the cryptography of a registered check-in phone.
 *
 * The phone makes a P-256 key pair in the browser (Web Crypto, marked non-extractable), so the private key cannot
 * be copied off the phone, not even by the learner. The server keeps only the public key and checks each check-in's
 * signature with it. Web Crypto signs in the raw r‖s form (64 bytes); OpenSSL expects DER, so this converts.
 */
final class PhoneKey
{
    /** Turn the phone's public key (base64 SPKI) into PEM, refusing anything but an EC P-256 key. */
    public static function pem(string $spkiBase64): string
    {
        $der = base64_decode(strtr($spkiBase64, '-_', '+/'), true);
        if ($der === false || strlen($der) < 80 || strlen($der) > 200) {
            throw ValidationException::withMessages(['public_key' => 'This phone sent a key we cannot read.']);
        }
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
        $key = openssl_pkey_get_public($pem);
        $details = $key === false ? false : openssl_pkey_get_details($key);
        if ($details === false || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_EC || ($details['ec']['curve_name'] ?? null) !== 'prime256v1') {
            throw ValidationException::withMessages(['public_key' => 'This phone sent a key we cannot read.']);
        }

        return $pem;
    }

    /** Whether a raw (r‖s, base64url) signature over the message was made by this key. */
    public static function verify(string $pem, string $message, string $signature): bool
    {
        $raw = base64_decode(strtr($signature, '-_', '+/'), true);
        if ($raw === false || strlen($raw) !== 64) {
            return false;
        }

        return openssl_verify($message, self::der($raw), $pem, OPENSSL_ALGO_SHA256) === 1;
    }

    /** What the phone signs: the purpose, the register, the one-time challenge, the action and the code on screen. */
    public static function message(string $session, string $nonce, string $action, string $code = ''): string
    {
        return "simuwork-attend|{$session}|{$nonce}|{$action}|{$code}";
    }

    /** Raw r‖s (32 + 32 bytes) to an ASN.1 DER ECDSA signature. */
    public static function der(string $raw): string
    {
        $int = static function (string $b): string {
            $b = ltrim($b, "\x00");
            if ($b === '' || ord($b[0]) > 0x7F) {
                $b = "\x00".$b;
            }

            return "\x02".chr(strlen($b)).$b;
        };
        $seq = $int(substr($raw, 0, 32)).$int(substr($raw, 32, 32));

        return "\x30".chr(strlen($seq)).$seq;
    }

    /** DER to raw r‖s (used by tests, which sign with OpenSSL like a phone would with Web Crypto). */
    public static function raw(string $der): string
    {
        $pos = 2;
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$pos + 1]);
            $out .= str_pad(ltrim(substr($der, $pos + 2, $len), "\x00"), 32, "\x00", STR_PAD_LEFT);
            $pos += 2 + $len;
        }

        return $out;
    }
}
