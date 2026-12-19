<?php

declare(strict_types=1);

namespace App\Documents;

/**
 * SF-3d: tick boxes on SETA forms. A box stands for one option ("Female", "Black African", "Yes"); it is ticked
 * when the learner's value says that option. Words are compared whole, so "Male" never ticks "Female", and "SA" reads
 * as "South African". A box with no option is ticked for any value other than no.
 */
final class Tick
{
    /** Empty boxes in Word forms, and the ticked box written in their place. */
    public const BOXES = ['☐', '□', '❑', '▢', '◻'];

    public const TICKED = '☒';

    public static function on(?string $value, ?string $match): bool
    {
        $v = self::words($value);
        if ($v === []) {
            return false;
        }
        if ($match === null || trim($match) === '') {
            return ! in_array(implode(' ', $v), ['no', 'false', '0', 'none', 'n'], true);
        }
        $m = self::words($match);

        return $m !== [] && array_diff($m, $v) === [];
    }

    /** @return list<string> */
    private static function words(?string $s): array
    {
        $out = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string) $s), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $w) {
            array_push($out, ...(in_array($w, ['sa', 'rsa'], true) ? ['south', 'african'] : [$w]));
        }

        return array_values(array_unique($out));
    }
}
