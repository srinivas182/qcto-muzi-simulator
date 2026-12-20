<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Srini, 20 Dec 2026 ("kaiwara-center@mayura-academy.julocodesimulators" was saved): an email address that can
 * actually receive mail. Well-formed, a dotted domain, and (outside tests) a domain with mail (MX) or address (A)
 * records, so a missing ".com" or a typo is caught before anything is sent.
 */
final class RealEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $email = trim((string) $value);
        $domain = mb_strtolower((string) substr(strrchr($email, '@') ?: '', 1));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,24}$/', $domain) !== 1) {
            $fail('Enter a full email address, e.g. name@academy.co.za.');

            return;
        }
        if (config('identity.email_dns', true) && ! checkdnsrr($domain.'.', 'MX') && ! checkdnsrr($domain.'.', 'A')) {
            $fail("No email can be delivered to \"{$domain}\". Check the address (for example a missing .co.za or .com).");
        }
    }
}
