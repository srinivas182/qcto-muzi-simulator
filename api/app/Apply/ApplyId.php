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
     * @return array{token: string, read: array{id_number: string, surname: string|null, first_names: string|null, date_of_birth: string, gender: string, citizenship: string}}|string the token and what was read, or an error code
     */
    public function scan(UploadedFile $photo): array|string
    {
        $mime = self::mime($photo);
        if ($mime === null) {
            return 'id_type';
        }
        $read = $this->reader->read((string) $photo->getRealPath(), $mime);
        if ($read === null) {
            return 'id_unreadable';
        }
        $path = $this->store($photo, 'ids');

        return ['token' => self::tokenFor($read, $path), 'read' => $read];
    }

    /** @param array{id_number: string, surname: string|null, first_names: string|null, date_of_birth: string, gender: string, citizenship: string} $read */
    public static function tokenFor(array $read, string $path): string
    {
        return Crypt::encryptString((string) json_encode($read + ['path' => $path, 'at' => time()]));
    }

    /** @return array{id_number: string, surname: string|null, first_names: string|null, path: string}|null */
    public static function fromToken(string $token): ?array
    {
        try {
            $data = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            return null;
        }
        if (! is_array($data) || ! isset($data['id_number'], $data['path'], $data['at']) || time() - (int) $data['at'] > self::TOKEN_HOURS * 3600) {
            return null;
        }

        return ['id_number' => (string) $data['id_number'], 'surname' => $data['surname'] ?? null, 'first_names' => $data['first_names'] ?? null, 'path' => (string) $data['path']];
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

    /** Stores a file encrypted on the private disk. */
    public function store(UploadedFile $file, string $folder): string
    {
        $path = "applications/{$folder}/".Str::uuid()->toString().'.bin';
        Storage::disk('local')->put($path, Crypt::encryptString((string) json_encode([
            'mime' => self::mime($file), 'name' => Str::limit($file->getClientOriginalName(), 120, ''), 'data' => base64_encode((string) file_get_contents((string) $file->getRealPath())),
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
