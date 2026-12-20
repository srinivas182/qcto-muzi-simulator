<?php

declare(strict_types=1);

namespace App\Documents;

use App\Audit\AuditLogger;
use App\Models\InductionRecord;
use App\Models\IssuedDocument;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\DomainService;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * SF-3a: the register of issued documents. Each document gets a number printed on it (DOC-2027-000123) and a QR
 * code that opens the academy's public check page, which shows only the document type, number, academy, issue
 * date and whether it still stands — never the learner's details. The file's SHA-256 is kept so a copy can be
 * matched to what was issued.
 *
 * Issue in two steps: `reserve()` before rendering (the number and QR go on the page), then `seal()` with the bytes.
 */
final class DocumentRegister
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function reserve(Tenant $tenant, string $kind, string $title, ?Model $subject = null, ?string $centreId = null, ?User $actor = null): IssuedDocument
    {
        $year = now()->format('Y');
        for ($try = 0; ; $try++) {
            $last = IssuedDocument::query()->where('number', 'like', "DOC-{$year}-%")->orderByDesc('number')->value('number');
            $next = sprintf('DOC-%s-%06d', $year, (is_string($last) ? (int) substr($last, -6) : 0) + 1);
            try {
                return IssuedDocument::query()->create([
                    'number' => $next, 'kind' => $kind, 'title' => $title,
                    'subject_type' => $subject === null ? null : Str::snake(class_basename($subject)), 'subject_id' => $subject?->getKey(),
                    'centre_id' => $centreId, 'code' => Str::random(24), 'issued_by' => $actor?->id, 'issued_at' => now(),
                    'issued_evidence' => SigningEvidence::issued($actor), // 5c-S
                ]);
            } catch (UniqueConstraintViolationException $e) {
                if ($try >= 3) {
                    throw $e;
                }
            }
        }
    }

    /** Fingerprint (and, with $keep, store privately) the issued file. */
    public function seal(IssuedDocument $doc, string $bytes, ?User $actor = null, bool $keep = false): IssuedDocument
    {
        $doc->sha256 = hash('sha256', $bytes);
        if ($keep) {
            $doc->path = "documents/{$doc->tenant_id}/{$doc->id}.pdf";
            Storage::disk('local')->put($doc->path, $bytes);
        }
        $doc->save();
        $this->audit->record('documents.issued', $doc, null, ['number' => $doc->number, 'kind' => $doc->kind], $actor);

        return $doc;
    }

    public function withdraw(IssuedDocument $doc, string $reason, User $actor): void
    {
        $doc->withdrawn_at = now();
        $doc->withdrawn_reason = $reason;
        $doc->save();
        $this->audit->record('documents.withdrawn', $doc, null, ['number' => $doc->number, 'reason' => $reason], $actor);
    }

    public static function checkUrl(Tenant $tenant, IssuedDocument $doc): string
    {
        return 'https://'.DomainService::primaryHost($tenant).'/verify/'.$doc->code;
    }

    /** The QR code for the check page, as a PNG data URI for documents. */
    public static function qr(string $url): string
    {
        $options = new QROptions(['outputType' => QROutputInterface::GDIMAGE_PNG, 'scale' => 4, 'quietzoneSize' => 1, 'outputBase64' => true]);

        return (new QRCode($options))->render($url);
    }

    /**
     * What the public check page may show.
     *
     * @return array{number: string, title: string, academy: string, issued_on: string, status: string, withdrawn_on: string|null}
     */
    public static function publicView(IssuedDocument $doc, Tenant $tenant): array
    {
        return [
            'number' => $doc->number, 'title' => $doc->title, 'academy' => $tenant->legal_name ?: $tenant->name,
            'issued_on' => $doc->issued_at->toDateString(), 'status' => $doc->withdrawn_at === null ? 'valid' : 'withdrawn',
            'withdrawn_on' => $doc->withdrawn_at?->toDateString(),
        ];
    }

    /**
     * 5c-S: the signatures on an issued document with their signing records. The public check shows who signed (by
     * role) and when, to the second; academy staff signed in see the full record (IP, device, location, map link).
     *
     * @return list<array{role: string, at: string|null, line: string|null, map: string|null}>
     */
    public static function signatures(IssuedDocument $doc, bool $full): array
    {
        $out = [];
        $add = function (string $role, ?array $e, ?Carbon $at, string $verb) use (&$out, $full): void {
            $when = isset($e['at']) ? Carbon::parse((string) $e['at']) : $at;
            $out[] = ['role' => $role, 'at' => $when?->copy()->tz((string) config('app.display_timezone'))->format('j M Y, H:i:s').($when !== null ? ' SAST' : ''),
                'line' => $full ? SigningEvidence::line($e, $verb, $at) : null, 'map' => $full ? SigningEvidence::mapUrl($e) : null];
        };
        if ($doc->kind === Induction::KIND) {
            $r = InductionRecord::query()->where('issued_document_id', $doc->id)->first();
            if ($r !== null) {
                $add('Learner', $r->learner_evidence, $r->learner_signed_at, 'Signed');
                $add('Academy (countersign)', $r->staff_evidence, $r->staff_signed_at, 'Countersigned');

                return $out;
            }
        }
        $add('Academy', $doc->issued_evidence, $doc->issued_at, 'Signed');

        return $out;
    }

    /** 5c-S: does an uploaded copy match the document exactly as issued? */
    public static function matches(IssuedDocument $doc, string $bytes): ?bool
    {
        return $doc->sha256 === null ? null : hash_equals($doc->sha256, hash('sha256', $bytes));
    }
}
