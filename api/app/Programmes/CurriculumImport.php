<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Ai\Claude;
use App\Audit\AuditLogger;
use App\Models\EvidenceRequirement;
use App\Models\Programme;
use App\Models\ProgrammeVersion;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * B1 "Build a programme in one go" (Srini, 10 Dec 2026): HQ uploads the QCTO curriculum document (PDF, Word or text)
 * and the AI reads it into the programme's structure: duty areas (modules), outcomes in the curriculum's words with
 * plain-English versions, and the evidence each needs. HQ checks the preview, then it becomes the programme's next
 * version (a platform admin may approve and publish it in the same step; anyone else sends it for review).
 *
 * Nothing is invented: the AI is told to copy the curriculum's own wording and to mark anything it can't find.
 */
final class CurriculumImport
{
    public const MAX_KB = 20 * 1024;

    /** B2: unit-standard qualifications run to 15–30 units, each a module of its own. */
    public const MAX_AREAS = 30;

    public const MAX_OUTCOMES = 25;

    public function __construct(
        private readonly Claude $ai,
        private readonly ProgrammeVersions $versions,
        private readonly ProgrammeStudio $studio,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    /**
     * Reads a curriculum file into a structure to preview. Nothing is saved.
     *
     * @return array{summary: string, purpose: string, qualifications: list<array<string, mixed>>, duty_areas: list<array<string, mixed>>, to_confirm: list<string>, file: string}
     */
    public function read(UploadedFile $file, Programme $programme): array
    {
        if (! $this->ai->configured()) {
            throw ValidationException::withMessages(['file' => 'Add the AI key in HQ → Settings first: the AI reads the curriculum for you.']);
        }
        $ext = strtolower($file->getClientOriginalExtension());
        $documents = [];
        $text = '';
        if ($ext === 'pdf') {
            $documents[] = ['media_type' => 'application/pdf', 'data' => base64_encode((string) file_get_contents($file->getRealPath()))];
        } elseif ($ext === 'docx') {
            $text = self::docxText($file->getRealPath());
        } elseif (in_array($ext, ['txt', 'md'], true)) {
            $text = (string) file_get_contents($file->getRealPath());
        } else {
            throw ValidationException::withMessages(['file' => 'Upload the curriculum as a PDF, Word (.docx) or text file.']);
        }
        if ($documents === [] && mb_strlen(trim($text)) < 200) {
            throw ValidationException::withMessages(['file' => 'The file has almost no text. If it is a scanned PDF, upload the PDF itself.']);
        }

        $data = $this->ai->json(
            'You read South African QCTO occupational curriculum documents and extract their structure exactly. Copy outcome wording from the document; '
            .'never invent outcomes, standards, credits or SAQA numbers. Where the document does not say something, leave it empty and list it in "to_confirm".',
            "Programme in our catalogue: {$programme->title} (code prefix {$programme->prefix}).\n"
            .($text !== '' ? "Curriculum text:\n".mb_substr($text, 0, 180000)."\n\n" : "The curriculum is the attached document.\n\n")
            .'Return {"summary":"two sentences on what the qualification prepares people for","purpose":"the purpose statement, shortened",'
            .'"qualifications":[{"kind":"occupational certificate|part qualification|skills programme","title":"...","saqa_id":"digits or empty","nqf_level":5,"credits":120}],'
            .'"duty_areas":[{"title":"module or work activity area, as named in the curriculum","credits":5,"outcomes":[{"statement":"the learning outcome or work activity, in the curriculum\'s words","plain_words":"the same in short plain English for a second-language learner"}],'
            .'"evidence":[{"description":"what the learner must show or submit","type":"document|photo|observation|sign_off|feedback|record"}]}],'
            .'"to_confirm":["anything unclear or missing"]}. Group outcomes the way the curriculum groups them (knowledge, practical and workplace modules). '
            .'Where the curriculum is built from unit standards, make one duty area per unit standard, titled "US <id>: <title>", with its specific outcomes as the outcomes and its credits in "credits" (null if not stated). '
            .'3 to '.self::MAX_AREAS.' duty areas.',
            32000,
            $documents,
        );

        $areas = [];
        foreach (array_slice(array_values(array_filter((array) ($data['duty_areas'] ?? []), 'is_array')), 0, self::MAX_AREAS) as $d) {
            $outcomes = [];
            foreach (array_slice(array_values(array_filter((array) ($d['outcomes'] ?? []), 'is_array')), 0, self::MAX_OUTCOMES) as $o) {
                $statement = trim((string) ($o['statement'] ?? ''));
                if ($statement !== '') {
                    $outcomes[] = ['statement' => Str::limit($statement, 1000, ''), 'plain_words' => Str::limit(trim((string) ($o['plain_words'] ?? '')), 300, '') ?: null];
                }
            }
            $evidence = [];
            foreach (array_slice(array_values(array_filter((array) ($d['evidence'] ?? []), 'is_array')), 0, 10) as $e) {
                $desc = trim((string) ($e['description'] ?? ''));
                if ($desc !== '') {
                    $evidence[] = ['description' => Str::limit($desc, 500, ''), 'type' => in_array($e['type'] ?? '', EvidenceRequirement::TYPES, true) ? $e['type'] : 'document', 'min_count' => 1];
                }
            }
            $title = trim((string) ($d['title'] ?? ''));
            if ($title !== '' && $outcomes !== []) {
                $areas[] = ['title' => Str::limit($title, 200, ''), 'credits' => is_numeric($d['credits'] ?? null) ? max(1, min(200, (int) $d['credits'])) : null, 'outcomes' => $outcomes, 'evidence' => $evidence];
            }
        }
        if ($areas === []) {
            throw ValidationException::withMessages(['file' => 'No modules or outcomes were found in this file. Is it the curriculum document?']);
        }
        $quals = [];
        foreach (array_slice(array_values(array_filter((array) ($data['qualifications'] ?? []), 'is_array')), 0, 3) as $q) {
            $quals[] = [
                'kind' => Str::limit(trim((string) ($q['kind'] ?? 'occupational certificate')), 60, ''), 'title' => Str::limit(trim((string) ($q['title'] ?? $programme->title)), 200, ''),
                'saqa_id' => preg_match('/^\d{3,8}$/', (string) ($q['saqa_id'] ?? '')) === 1 ? (string) $q['saqa_id'] : null,
                'nqf_level' => is_numeric($q['nqf_level'] ?? null) ? max(1, min(10, (int) $q['nqf_level'])) : null,
                'credits' => is_numeric($q['credits'] ?? null) ? max(1, min(1000, (int) $q['credits'])) : null, 'source_text' => 'From the curriculum document '.Str::limit($file->getClientOriginalName(), 120, ''),
            ];
        }

        return [
            'summary' => Str::limit(trim((string) ($data['summary'] ?? '')), 1000, ''),
            'purpose' => Str::limit(trim((string) ($data['purpose'] ?? '')), 2000, ''),
            'qualifications' => $quals,
            'duty_areas' => $areas,
            'to_confirm' => array_values(array_map(fn ($t) => Str::limit((string) $t, 300, ''), array_filter((array) ($data['to_confirm'] ?? []), 'is_string'))),
            'file' => Str::limit($file->getClientOriginalName(), 200, ''),
        ];
    }

    /**
     * C6c: curriculum outcomes are numbered by module (TS-M1.1), never like the workplace-outcome guide (TS-1.1), so a
     * code never means two things across versions.
     */
    public static function code(Programme $programme, int $module, int $n): string
    {
        return "{$programme->prefix}-M{$module}.{$n}";
    }

    /**
     * Saves a previewed structure as the programme's next version. A platform admin may publish it straight away;
     * otherwise it is sent for review. Outcomes are numbered by module (TS-M1.1). On publishing, the programme's content
     * comes across with its earlier outcome codes kept as sources, to be linked through the expert-confirmed crosswalk
     * (C6c). $fresh is kept for older callers and no longer changes anything: content is never left behind.
     *
     * @param  array<string, mixed>  $structure
     */
    public function apply(Programme $programme, array $structure, bool $publish, User $actor, bool $fresh = false, bool $launch = true): ProgrammeVersion
    {
        return $this->context->runAs(null, function () use ($programme, $structure, $publish, $actor, $fresh, $launch): ProgrammeVersion {
            if ($programme->openDraft()->exists()) {
                throw ValidationException::withMessages(['draft' => 'This programme already has a draft. Finish or discard it in Programmes first.']);
            }
            $published = $programme->published()->first();
            $base = $published instanceof ProgrammeVersion ? ProgrammePresenter::version($published) : [];
            $areas = [];
            foreach (array_values((array) ($structure['duty_areas'] ?? [])) as $i => $d) {
                $n = $i + 1;
                $areas[] = [
                    'number' => $n, 'title' => (string) $d['title'], 'credits' => isset($d['credits']) && is_numeric($d['credits']) ? max(1, min(200, (int) $d['credits'])) : null,
                    // P1b: a module pack brings its QCTO codes (PYP-KM03-KT01); a curriculum read by AI is numbered by module.
                    'outcomes' => array_map(fn (array $o, int $k) => ['code' => isset($o['code']) && is_string($o['code']) ? $o['code'] : self::code($programme, $n, $k + 1), 'statement' => (string) $o['statement'], 'plain_words' => $o['plain_words'] ?? null], array_values((array) $d['outcomes']), array_keys(array_values((array) $d['outcomes']))),
                    'evidence' => array_values((array) ($d['evidence'] ?? [])),
                ];
            }
            $content = [
                'summary' => (string) ($structure['summary'] ?? '') ?: ($base['summary'] ?? ''),
                'purpose' => (string) ($structure['purpose'] ?? '') ?: ($base['purpose'] ?? ''),
                'occupations' => ($structure['occupations'] ?? []) !== [] ? array_values((array) $structure['occupations']) : ($base['occupations'] ?? []), 'workplace_requirements' => $base['workplace_requirements'] ?? [], 'tools' => $base['tools'] ?? [],
                'to_confirm' => array_values((array) ($structure['to_confirm'] ?? [])),
                'qualifications' => array_map(fn (array $q) => [
                    'kind' => (string) ($q['kind'] ?? 'occupational certificate'), 'saqa_id' => $q['saqa_id'] ?? null, 'title' => (string) ($q['title'] ?? $programme->title),
                    'nqf_level' => $q['nqf_level'] ?? null, 'credits' => $q['credits'] ?? null, 'source_text' => (string) (($q['source_text'] ?? '') ?: 'From the curriculum document'),
                ], array_values(($structure['qualifications'] ?? []) !== [] ? (array) $structure['qualifications'] : ($base['qualifications'] ?? []))),
                'duty_areas' => $areas,
            ];
            $draft = $this->versions->createDraft($programme, $content, ['imported_from' => $structure['file'] ?? 'curriculum', 'imported_at' => now()->toIso8601String(), 'fresh' => $fresh] + (isset($structure['pack']) ? ['pack' => $structure['pack']] : []), $actor, 'Imported from the curriculum document '.($structure['file'] ?? ''));
            $this->audit->record('programmes.curriculum_imported', $draft, null, ['duty_areas' => count($areas), 'outcomes' => array_sum(array_map(fn ($a) => count($a['outcomes']), $areas))], $actor);
            $this->studio->submit($programme, 'Imported from the curriculum document.', $actor);
            if ($publish && $actor->hasPermission('roles.manage_platform')) {
                $this->studio->approve($programme, 'Checked on import.', $actor);
                $published = $this->studio->publish($programme, $actor);
                // Import is the only click (Srini, 13 Dec 2026): the programme launches by itself: everything live,
                // content linked to the curriculum, gaps drafted, the final practical, presenter videos and previews.
                if ($launch && (bool) config('content.auto_launch')) {
                    app(ProgrammeLaunch::class)->start($programme->refresh(), $actor, videos: true);
                }

                return $published;
            }

            return $draft->refresh();
        }, platform: true);
    }

    /** The text of a Word document (its paragraphs, in order). */
    public static function docxText(string $path): string
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['file' => 'This Word file could not be opened.']);
        }
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        $xml = (string) preg_replace(['/<w:tab\/>/', '/<\/w:p>/', '/<w:br\/>/'], ["\t", "\n", "\n"], $xml);

        return html_entity_decode(trim((string) preg_replace("/\n{3,}/", "\n\n", strip_tags($xml))), ENT_QUOTES | ENT_XML1);
    }
}
