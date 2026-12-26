<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Security\Threats;
use App\Security\UploadScanner;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * SEC-5: every file in every request is checked (UploadScanner) before any controller sees it, so no upload point
 * can forget. A refused file answers 422 with a plain reason under its field name, and is recorded for HQ → Security
 * (name's extension, size and fingerprint only; the file itself is never kept).
 */
final class ScanUploads
{
    public function __construct(private readonly UploadScanner $scanner, private readonly Threats $threats) {}

    public function handle(Request $request, Closure $next): Response
    {
        foreach (self::files($request->allFiles()) as $field => $file) {
            $verdict = $this->scanner->check($file);
            if ($verdict['ok']) {
                continue;
            }
            $reason = (string) $verdict['reason'];
            $user = auth('sanctum')->user();
            $this->threats->record($reason === 'virus' ? 'virus' : ($reason === 'scanner_down' ? 'scanner_down' : 'bad_upload'), $request->ip(), $user instanceof User ? $user : null, array_filter([
                'reason' => $reason, 'ext' => mb_substr(strtolower($file->getClientOriginalExtension()), 0, 10), 'bytes' => $file->getSize(),
                'sha256' => $file->getRealPath() === false ? null : hash_file('sha256', $file->getRealPath()), 'found' => $verdict['detail'] ?? null,
                'path' => mb_substr($request->path(), 0, 120),
            ]), Threats::country($request));

            return response()->json(['message' => $verdict['message'], 'errors' => [$field => [$verdict['message']]]], $reason === 'scanner_down' ? 503 : 422)
                ->header('Retry-After', $reason === 'scanner_down' ? '60' : '0');
        }

        return $next($request);
    }

    /**
     * Every uploaded file with its field name in dot form (photos.0, evidence.file).
     *
     * @param  array<array-key, mixed>  $files
     * @return iterable<string, UploadedFile>
     */
    private static function files(array $files, string $prefix = ''): iterable
    {
        foreach ($files as $key => $value) {
            $name = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            if ($value instanceof UploadedFile) {
                yield $name => $value;
            } elseif (is_array($value)) {
                yield from self::files($value, $name);
            }
        }
    }
}
