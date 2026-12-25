<?php

declare(strict_types=1);

namespace App\Apply;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * U7-3a (Srini, 18 Dec 2026): the identity step of applying. An SA ID photo is read on upload: unreadable photos
 * are refused at once with tips to retake; a readable one fills the form and is carried to the next step in a
 * sealed token, so the ID number cannot be changed and the names typed must match the ID. Files are stored
 * encrypted, never public. Certified copies older than 6 months are refused; 3 to 6 months is flagged.
 */
final class ApplyId
{
    public const MAX_BYTES = 8 * 1024 * 1024;

    public const TOKEN_HOURS = 2;

    public function __construct(private readonly IdReader $reader) {}

    /**
     * 20 Dec 2026 (Srini: sample IDs could not be read, so nobody could apply): an ID that cannot be read no longer
     * stops the application. The photo is kept and the applicant types the ID number instead; the provider sees
     * "ID typed, check it against the photo".
     *
     * @return array{token: string, read: array{id_number: string, surname: string|null, first_names: string|null, date_of_birth: string, gender: string, citizenship: string}|null, problem: string|null}|string the token, what was read (null: type it), or an error code
     */
    public function scan(UploadedFile $photo): array|string
    {
        $mime = self::mime($photo);
        if ($mime === null) {
            return 'id_type';
        }
        $read = $this->reader->read((string) $photo->getRealPath(), $mime);
        $path = $this->store($photo, 'ids');
        if ($read === null) {
            return ['token' => self::manualToken($path), 'read' => null, 'problem' => $this->reader->problem === 'checksum' ? 'id_checksum' : 'id_unreadable'];
        }

        return ['token' => self::tokenFor($read, $path), 'read' => $read, 'problem' => null];
    }

    /** A token for a photo that could not be read: the applicant types the ID number. */
    public static function manualToken(string $path): string
    {
        return Crypt::encryptString((string) json_encode(['id_number' => null, 'manual' => true, 'path' => $path, 'at' => time()]));
    }

    /** @param array{id_number: string, surname: string|null, first_names: string|null, date_of_birth: string, gender: string, citizenship: string} $read */
    public static function tokenFor(array $read, string $path): string
    {
        return Crypt::encryptString((string) json_encode($read + ['path' => $path, 'at' => time()]));
    }

    /** @return array{id_number: string|null, surname: string|null, first_names: string|null, path: string}|null id_number null: the photo could not be read, the applicant types the number */
    public static function fromToken(string $token): ?array
    {
        try {
            $data = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            return null;
        }
        if (! is_array($data) || ! isset($data['path'], $data['at']) || (! isset($data['id_number']) && empty($data['manual'])) || time() - (int) $data['at'] > self::TOKEN_HOURS * 3600) {
            return null;
        }

        return ['id_number' => isset($data['id_number']) ? (string) $data['id_number'] : null, 'surname' => $data['surname'] ?? null, 'first_names' => $data['first_names'] ?? null, 'path' => (string) $data['path']];
    }

    /**
     * OB-13 (Varad #1): a file the applicant already uploaded is kept when the form comes back with a mistake, so they
     * do not choose it again. The token names the stored file and its kind; it lasts as long as an ID scan token.
     */
    public static function keepToken(string $kind, string $path, string $name): string
    {
        return Crypt::encryptString((string) json_encode(['kept' => $kind, 'path' => $path, 'name' => $name, 'at' => time()]));
    }

    /** @return array{path: string, name: string}|null the kept file of this kind, or null if the token is not valid */
    public static function fromKeptToken(string $kind, mixed $token): ?array
    {
        if (! is_string($token) || $token === '' || strlen($token) > 2000) {
            return null;
        }
        try {
            $data = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            return null;
        }
        if (! is_array($data) || ($data['kept'] ?? null) !== $kind || ! is_string($data['path'] ?? null) || ! str_starts_with($data['path'], 'applications/kept/')
            || time() - (int) ($data['at'] ?? 0) > self::TOKEN_HOURS * 3600 || ! Storage::disk('local')->exists($data['path'])) {
            return null;
        }

        return ['path' => $data['path'], 'name' => (string) ($data['name'] ?? '')];
    }

    /** A JPEG, PNG or PDF of at most 8 MB, by its content. */
    public static function mime(UploadedFile $file): ?string
    {
        if (! $file->isValid() || (int) $file->getSize() > self::MAX_BYTES) {
            return null;
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file((string) $file->getRealPath());

        return in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true) ? $mime : null;
    }

    public const CV_TYPES = ['application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/msword'];

    /** 20 Dec 2026: a CV as PDF or Word, up to 5 MB, by its content. */
    public static function cvMime(UploadedFile $file): ?string
    {
        if (! $file->isValid() || (int) $file->getSize() > 5 * 1024 * 1024) {
            return null;
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file((string) $file->getRealPath());
        if ($mime === 'application/zip' && str_ends_with(strtolower($file->getClientOriginalName()), '.docx')) {
            $mime = self::CV_TYPES[1]; // some systems see a .docx only as a zip
        }

        return in_array($mime, self::CV_TYPES, true) ? $mime : null;
    }

    /** Stores a file encrypted on the private disk. */
    public function store(UploadedFile $file, string $folder, ?string $mime = null): string
    {
        $path = "applications/{$folder}/".Str::uuid()->toString().'.bin';
        Storage::disk('local')->put($path, Crypt::encryptString((string) json_encode([
            'mime' => $mime ?? self::mime($file), 'name' => Str::limit($file->getClientOriginalName(), 120, ''), 'data' => base64_encode((string) file_get_contents((string) $file->getRealPath())),
        ])));

        return $path;
    }

    /** @return array{mime: string, name: string, data: string} the decrypted file */
    public static function open(string $path): array
    {
        $f = json_decode(Crypt::decryptString((string) Storage::disk('local')->get($path)), true);

        return ['mime' => (string) ($f['mime'] ?? 'application/octet-stream'), 'name' => (string) ($f['name'] ?? 'document'), 'data' => (string) base64_decode((string) ($f['data'] ?? ''))];
    }

    /**
     * Checks a certified copy's stamp date: refused in the future or older than 6 months; flagged at 3 to 6 months.
     *
     * @return 'ok'|'warn'|'certified_old'|'certified_future'|'certified_date'
     */
    public static function certifiedAge(string $date): string
    {
        try {
            $on = Carbon::createFromFormat('Y-m-d', $date)?->startOfDay();
        } catch (\Throwable) {
            return 'certified_date';
        }
        if ($on === null) {
            return 'certified_date';
        }
        if ($on->isFuture()) {
            return 'certified_future';
        }
        if ($on->lt(today()->subMonths(6))) {
            return 'certified_old';
        }

        return $on->lt(today()->subMonths(3)) ? 'warn' : 'ok';
    }
}
