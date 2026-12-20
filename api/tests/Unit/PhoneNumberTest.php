<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Identity\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PhoneNumberTest extends TestCase
{
    /** @return array<string, array{string, string|null}> */
    public static function numbers(): array
    {
        return [
            'local spaced' => ['082 123 4567', '+27821234567'],
            'local' => ['0821234567', '+27821234567'],
            'international' => ['+27 82 123 4567', '+27821234567'],
            'country code no plus' => ['27821234567', '+27821234567'],
            'double zero' => ['0027821234567', '+27821234567'],
            'without its 0' => ['82 123 4567', '+27821234567'], // 20 Dec 2026
            'foreign' => ['+263 77 123 4567', '+263771234567'],
            'too short' => ['082 123', null],
            'SA too long' => ['08212345678', null],
            'letters' => ['call me', null],
        ];
    }

    #[DataProvider('numbers')]
    public function test_normalises_to_e164(string $input, ?string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalise($input));
    }

    public function test_masks_for_display(): void
    {
        $this->assertSame('+27 •• ••• 4567', PhoneNumber::mask('+27821234567'));
    }

    public function test_known_countries_need_the_right_number_of_digits(): void
    {
        // OB-5c (Srini): an Indian number with 4 digits missing was saved and could never sign in.
        $this->assertNull(PhoneNumber::normalise('+913511765'));
        $this->assertNull(PhoneNumber::normalise('+91 5113511765')); // Indian mobiles start 6-9
        $this->assertSame('+919113511765', PhoneNumber::normalise('+91 91135 11765'));
        $this->assertSame('+263771234567', PhoneNumber::normalise('+263 77 123 4567'));
        $this->assertNull(PhoneNumber::normalise('+26377123'));
        $this->assertSame('+14155550100', PhoneNumber::normalise('+1 415 555 0100'));
        $this->assertSame('+33612345678', PhoneNumber::normalise('+33 6 12 34 56 78')); // other countries: the general check
    }
}
