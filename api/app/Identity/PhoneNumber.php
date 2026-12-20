<?php

declare(strict_types=1);

namespace App\Identity;

/**
 * Normalises phone numbers to E.164. South African local formats are accepted:
 * 082 123 4567, 0821234567, 82 123 4567 (no 0), 27821234567, +27 82 123 4567 → +27821234567.
 */
final class PhoneNumber
{
    /**
     * Digits after the country code for the countries our learners and staff come from (longest code first):
     * [allowed lengths, pattern the national number must match or null].
     *
     * @var array<int, array{0: list<int>, 1: string|null}>
     */
    private const LENGTHS = [
        263 => [[9], null], 267 => [[7, 8], null], 266 => [[8], null], 268 => [[8], null], 258 => [[8, 9], null],
        264 => [[8, 9], null], 260 => [[9], null], 265 => [[7, 9], null], 254 => [[9], null], 234 => [[8, 10], null],
        27 => [[9], null], 91 => [[10], '/^[6-9]/'], 44 => [[10], null], 1 => [[10], null],
    ];

    public static function normalise(string $input, string $defaultCountryCode = '27'): ?string
    {
        $digits = preg_replace('/\D+/', '', $input) ?? '';
        $hasPlus = str_starts_with(trim($input), '+');

        if ($digits === '') {
            return null;
        }

        if (! $hasPlus) {
            if (str_starts_with($digits, '00')) {
                $digits = substr($digits, 2);
            } elseif (str_starts_with($digits, '0')) {
                $digits = $defaultCountryCode.substr($digits, 1);
            } elseif (strlen($digits) === 9 && $defaultCountryCode === '27') {
                // 20 Dec 2026 (Srini): "82 123 4567" typed without its 0 is a South African number, not +821234567.
                $digits = '27'.$digits;
            }
        }

        if (! preg_match('/^[1-9]\d{7,14}$/', $digits)) {
            return null;
        }

        // OB-5c (Srini: "+913511765" was accepted for an Indian number missing 4 digits): known countries must have
        // the right number of digits after the country code.
        foreach (self::LENGTHS as $cc => $rule) {
            if (str_starts_with($digits, (string) $cc)) {
                $national = substr($digits, strlen((string) $cc));
                if (! in_array(strlen($national), $rule[0], true) || ($rule[1] !== null && preg_match($rule[1], $national) !== 1)) {
                    return null;
                }
                break;
            }
        }

        return '+'.$digits;
    }

    /** +27821234567 → +27 •• ••• 4567 (for showing which number a code went to). */
    public static function mask(string $e164): string
    {
        return substr($e164, 0, 3).' •• ••• '.substr($e164, -4);
    }
}
