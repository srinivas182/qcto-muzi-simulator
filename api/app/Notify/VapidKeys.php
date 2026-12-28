<?php

declare(strict_types=1);

namespace App\Notify;

use RuntimeException;

/** PUSH-1: a new VAPID key pair (P-256), base64url as browsers expect. Plain PHP so deploy.sh can run it. */
final class VapidKeys
{
    /** @return array{public: string, private: string} */
    public static function make(): array
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $d = $key === false ? false : openssl_pkey_get_details($key);
        if ($d === false || ! isset($d['ec']['x'], $d['ec']['y'], $d['ec']['d'])) {
            throw new RuntimeException('Could not make a key pair.');
        }
        $pad = fn (string $b): string => str_pad($b, 32, "\0", STR_PAD_LEFT);
        $b64 = fn (string $b): string => rtrim(strtr(base64_encode($b), '+/', '-_'), '=');

        return ['public' => $b64("\x04".$pad($d['ec']['x']).$pad($d['ec']['y'])), 'private' => $b64($pad($d['ec']['d']))];
    }
}
