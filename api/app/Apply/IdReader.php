<?php

declare(strict_types=1);

namespace App\Apply;

use App\Learners\SaIdNumber;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * U7-3a (Srini, 18 Dec 2026): reads a photo of a South African ID (smart card or green book) on our own server
 * (tesseract; nothing leaves the server). It finds the 13-digit ID number (checked with its check digit) and, where
 * the card shows them, the surname and names. Date of birth, gender and citizenship come from the number itself.
 */
final class IdReader
{
    /**
     * @return array{id_number: string, surname: string|null, first_names: string|null, date_of_birth: string, gender: string, citizenship: string}|null null when the ID cannot be read
     */
    public function read(string $path, string $mime): ?array
    {
        $dir = storage_path('app/tmp/id-'.Str::uuid()->toString());
        File::ensureDirectoryExists($dir);
        try {
            $image = $path;
            if ($mime === 'application/pdf') {
                Process::timeout(30)->run(['pdftoppm', '-r', '200', '-png', '-f', '1', '-l', '1', $path, $dir.'/page']);
                $image = collect(glob($dir.'/page*.png') ?: [])->first() ?? $path;
            }
            foreach (['3', '6', '11'] as $psm) {
                $run = Process::timeout(40)->run(['tesseract', $image, 'stdout', '--psm', $psm, '-l', 'eng']);
                if (! $run->successful()) {
                    continue;
                }
                $found = self::parse($run->output());
                if ($found !== null) {
                    return $found;
                }
            }

            return null;
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /**
     * @return array{id_number: string, surname: string|null, first_names: string|null, date_of_birth: string, gender: string, citizenship: string}|null
     */
    public static function parse(string $text): ?array
    {
        $number = null;
        // Digits may be read with spaces, or with look-alike letters (O for 0, I or l for 1, S for 5, B for 8).
        preg_match_all('/[0-9OoIlSB][0-9OoIlSB ]{11,18}[0-9OoIlSB]/', $text, $m);
        foreach ($m[0] as $candidate) {
            $digits = strtr(str_replace(' ', '', $candidate), ['O' => '0', 'o' => '0', 'I' => '1', 'l' => '1', 'S' => '5', 'B' => '8']);
            if (strlen($digits) === 13 && SaIdNumber::parse($digits) !== null && preg_match('/\d{6}/', $candidate) === 1) {
                $number = $digits;
                break;
            }
        }
        if ($number === null) {
            return null;
        }
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $text) ?: []), fn (string $l) => $l !== ''));
        $after = function (string $label) use ($lines): ?string {
            foreach ($lines as $i => $line) {
                if (preg_match('/^(?:[A-Z\/]+\s*\/\s*)?'.$label.'\b[:\s]*(.*)$/i', $line, $hit) !== 1) {
                    continue;
                }
                $value = self::name($hit[1]) ?? self::name($lines[$i + 1] ?? '');
                if ($value !== null) {
                    return $value;
                }
            }

            return null;
        };
        $parsed = (array) SaIdNumber::parse($number);

        return [
            'id_number' => $number,
            'surname' => $after('surname'),
            'first_names' => $after('(?:fore)?names'),
            'date_of_birth' => (string) $parsed['date_of_birth'], 'gender' => (string) $parsed['gender'], 'citizenship' => (string) $parsed['citizenship'],
        ];
    }

    /** A name as printed on an ID (capital letters, spaces, hyphens, apostrophes), or null. */
    private static function name(string $s): ?string
    {
        $s = trim($s);

        return preg_match("/^[A-ZÀ-Ý][A-ZÀ-Ý '\-]{1,60}$/u", $s) === 1 ? $s : null;
    }

    /** Whether what the applicant typed is the name on the ID (capitals, spaces and accents ignored; one OCR slip allowed). */
    public static function sameName(string $typed, string $read): bool
    {
        $n = fn (string $s) => preg_replace('/[^A-Z]/', '', strtoupper(Str::ascii($s))) ?? '';

        return levenshtein($n($typed), $n($read)) <= 1;
    }
}
