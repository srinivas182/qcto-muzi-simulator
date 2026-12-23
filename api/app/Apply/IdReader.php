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
    /** Seconds spent trying before giving up (the applicant is waiting). */
    private const BUDGET = 25; // OB-9: real phone photos (12 MP, glare) needed more than 15 s on the 2-core server

    /** 20 Dec 2026: why the last read failed: a 13-digit number was found but its check digit is wrong (a sample ID). */
    public ?string $problem = null;

    /**
     * 20 Dec 2026 (Srini: four sample ID PDFs could not be read): text in a PDF is taken directly; otherwise each page
     * (up to two) is tried as it is, cleaned (grey, enlarged, sharper contrast) and turned a quarter, half and three
     * quarters, with a full-text and a digits-only pass, until the ID number is found.
     *
     * @return array{id_number: string, surname: string|null, first_names: string|null, date_of_birth: string, gender: string, citizenship: string}|null null when the ID cannot be read
     */
    public function read(string $path, string $mime): ?array
    {
        $this->problem = null;
        $started = microtime(true);
        $dir = storage_path('app/tmp/id-'.Str::uuid()->toString());
        File::ensureDirectoryExists($dir);
        try {
            $pages = [$path];
            if ($mime === 'application/pdf') {
                $text = Process::timeout(20)->run(['pdftotext', '-layout', '-l', '2', $path, '-']);
                if ($text->successful() && ($found = $this->found($text->output())) !== null) {
                    return $found;
                }
                Process::timeout(40)->run(['pdftoppm', '-r', '300', '-png', '-f', '1', '-l', '2', $path, $dir.'/page']);
                $pages = glob($dir.'/page*.png') ?: [];
                sort($pages);
            }
            // OB-10 (Srini, 23 Dec 2026: real smart ID cards were not read): the back of a smart ID card carries the
            // details in barcodes (PDF417: surname|names|sex|nationality|ID number|…; Code 39: the ID number). A barcode
            // is read exactly, in about a second, so it is tried first on every page.
            $numberOnly = null;
            foreach ($pages as $page) {
                $bar = $this->fromBarcodes($page);
                if ($bar !== null && $bar['surname'] !== null) {
                    return $bar;
                }
                $numberOnly ??= $bar;
            }
            $digits = ['--psm', '11', '-c', 'tessedit_char_whitelist=0123456789 '];
            foreach ($pages as $n => $page) {
                foreach ($this->variants($page, $dir.'/p'.$n) as $k => $image) {
                    // The page as it is gets the full passes (names too); the cleaned and turned copies look for the number.
                    foreach ($k === 0 ? [['--psm', '3'], ['--psm', '6'], ['--psm', '11']] : ($k === 1 ? [['--psm', '6'], $digits] : [$digits]) as $args) {
                        if (microtime(true) - $started > self::BUDGET) {
                            return $numberOnly;
                        }
                        $run = Process::timeout(30)->run(['tesseract', $image, 'stdout', ...$args, '-l', 'eng']);
                        if ($run->successful() && ($found = $this->found($run->output())) !== null) {
                            if ($found['surname'] === null && $args === $digits) { // found by digits only: read the names from the same picture
                                $full = Process::timeout(30)->run(['tesseract', $image, 'stdout', '--psm', '6', '-l', 'eng']);
                                $named = $full->successful() ? self::parse($full->output()) : null;
                                if ($named !== null && $named['id_number'] === $found['id_number']) {
                                    return $named;
                                }
                            }

                            return $found;
                        }
                    }
                }
            }

            return $numberOnly;
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /**
     * OB-10: the details from an ID's barcodes, or null. A PDF417 from a smart ID card gives the surname, names and
     * ID number; a Code 39 (smart card or green ID book) gives the number only. The number must pass its check digit.
     *
     * @return array{id_number: string, surname: string|null, first_names: string|null, date_of_birth: string, gender: string, citizenship: string}|null
     */
    private function fromBarcodes(string $image): ?array
    {
        $run = Process::timeout(20)->run(['python3', '-I', resource_path('bin/id_barcodes.py'), $image]);
        $texts = $run->successful() ? json_decode($run->output(), true) : null;

        return is_array($texts) && array_is_list($texts) ? self::barcodes(array_map('strval', $texts)) : null;
    }

    /**
     * @param  list<string>  $texts  what the barcodes on one picture hold
     * @return array{id_number: string, surname: string|null, first_names: string|null, date_of_birth: string, gender: string, citizenship: string}|null
     */
    public static function barcodes(array $texts): ?array
    {
        $best = null;
        foreach ($texts as $text) {
            $fields = array_map('trim', explode('|', $text));
            foreach ($fields as $i => $field) {
                $digits = preg_replace('/\s+/', '', $field) ?? '';
                if (preg_match('/^\d{13}$/', $digits) !== 1 || ($parsed = SaIdNumber::parse($digits)) === null) {
                    continue;
                }
                $parsed = (array) $parsed;
                $named = count($fields) > 4 && $i >= 2; // PDF417: surname|names|… before the number
                $read = ['id_number' => $digits, 'surname' => $named ? self::name(mb_strtoupper($fields[0])) : null,
                    'first_names' => $named ? self::name(mb_strtoupper($fields[1])) : null,
                    'date_of_birth' => (string) $parsed['date_of_birth'], 'gender' => (string) $parsed['gender'], 'citizenship' => (string) $parsed['citizenship']];
                if ($read['surname'] !== null) {
                    return $read;
                }
                $best ??= $read;
            }
        }

        return $best;
    }

    /** @return array{id_number: string, surname: string|null, first_names: string|null, date_of_birth: string, gender: string, citizenship: string}|null */
    private function found(string $text): ?array
    {
        $read = self::parse($text);
        if ($read === null && self::badCheckDigit($text)) {
            $this->problem = 'checksum';
        }

        return $read;
    }

    /**
     * The page as it is, then cleaned, then cleaned and turned 90, 270 and 180 degrees (phone photos are often sideways).
     *
     * @return \Generator<int, string>
     */
    private function variants(string $image, string $base): \Generator
    {
        $raw = @file_get_contents($image);
        $img = $raw !== false ? @imagecreatefromstring($raw) : false;
        if ($img === false) {
            yield $image;

            return;
        }
        // OB-9 (Srini, 23 Dec 2026: real IDs from friends were not read): a phone photo is turned the way the camera
        // held it, and a 12-megapixel photo is brought down to about 2400 pixels first: tesseract reads ID print best
        // at that size and is several times faster, so every pass fits in the time.
        $upright = self::upright($img, $image);
        $w = imagesx($upright);
        $h = imagesy($upright);
        $long = max($w, $h);
        if ($upright === $img && $long <= 2600) {
            yield $image; // already a good size and the right way up: read it as it is first
        }
        $img = $upright;
        if ($long > 2600) {
            $scaled = imagescale($img, (int) round($w * 2400 / $long), (int) round($h * 2400 / $long), IMG_BICUBIC);
            $img = $scaled !== false ? $scaled : $img;
        } elseif ($w < 1600) { // small photos (a WhatsApp copy): enlarge so the digits are big enough to read
            $scaled = imagescale($img, 1800, (int) round($h * 1800 / max(1, $w)), IMG_BICUBIC);
            $img = $scaled !== false ? $scaled : $img;
        }
        $first = "{$base}-as-is.png";
        imagepng($img, $first, 1);
        yield $first;
        imagefilter($img, IMG_FILTER_GRAYSCALE);
        imagefilter($img, IMG_FILTER_CONTRAST, -35);
        foreach ([0, 90, 270, 180] as $deg) {
            $turned = $deg === 0 ? $img : imagerotate($img, $deg, 0xFFFFFF);
            if ($turned === false) {
                continue;
            }
            $file = "{$base}-{$deg}.png";
            imagepng($turned, $file, 1);
            yield $file;
        }
        // OB-9: glare and a pale background: much stronger contrast and a sharpen, then the digits pass again.
        imagefilter($img, IMG_FILTER_CONTRAST, -60);
        imageconvolution($img, [[-1, -1, -1], [-1, 16, -1], [-1, -1, -1]], 8, 0);
        $file = "{$base}-strong.png";
        imagepng($img, $file, 1);
        yield $file;
    }

    /** The photo the way the camera held it (EXIF orientation), when the photo says so. */
    private static function upright(\GdImage $img, string $path): \GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($path) : false;
        $turn = match (is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1) {
            3 => 180, 6 => 270, 8 => 90, default => 0
        };
        $turned = $turn === 0 ? $img : imagerotate($img, $turn, 0);

        return $turned !== false ? $turned : $img;
    }

    /** Whether the text holds 13 digits in a row that are not a valid SA ID number (a specimen or a mistyped sample). */
    public static function badCheckDigit(string $text): bool
    {
        preg_match_all('/(?<!\d)\d{6}\s?\d{4}\s?\d{3}(?!\d)/', $text, $m);
        foreach ($m[0] as $c) {
            $digits = str_replace(' ', '', $c);
            if (SaIdNumber::parse($digits) === null && preg_match('/^\d{2}(0[1-9]|1[0-2])(0[1-9]|[12]\d|3[01])/', $digits) === 1) {
                return true;
            }
        }

        return false;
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
