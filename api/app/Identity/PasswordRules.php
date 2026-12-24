<?php

declare(strict_types=1);

namespace App\Identity;

use Illuminate\Validation\Rules\Password;

/**
 * SEC-1a: one password rule everywhere a password is chosen: at least 10 characters and, unless switched off (tests),
 * not found in public data leaks. Have I Been Pwned is asked with k-anonymity: only the first 5 characters of the
 * password's SHA-1 hash leave the server. If the service cannot be reached, the password is accepted.
 */
final class PasswordRules
{
    public static function rule(): Password
    {
        $rule = Password::min(10)->max(200);

        return config('identity.breached_password_check') === true ? $rule->uncompromised() : $rule;
    }
}
