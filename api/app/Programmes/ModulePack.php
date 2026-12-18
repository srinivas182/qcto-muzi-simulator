<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Audit\AuditLogger;
use App\Models\Programme;
use App\Models\ProgrammeSource;
use App\Models\ProgrammeVersion;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

/**
 * Module pack import (P1b, Srini, 14 Dec 2026). HQ uploads the .zip Muzi sends for a QCTO skills programme: the
 * curriculum plus, for every module, the learner guide, workbook, facilitator guide, summative assessment and memo, and
 * the practicals. The structure is read word for word (ModulePackParser, no AI), it becomes the programme's next
 * version with the QCTO codes as outcome codes, and every document is kept as source material for lessons, videos,
 * questions and simulators. Nothing is launched: HQ launches once the material is checked.
 */
final class ModulePack
{
    public const MAX_KB = 307200; // 300 MB upload (U2-3: Technical Support's pack is 259 MB)

    private const MAX_ENTRIES = 600;

    private const MAX_UNPACKED = 500 * 1024 * 1024;

    private const READABLE = ['docx', 'pdf', 'doc', 'txt', 'md'];

    public function __construct(
        private readonly ModulePackParser $parser,
        private readonly CurriculumImport $curriculum,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
        private readonly UnitStandardPack $unitStandards,
        private readonly StandardsFolderPack $standardFolders,
    ) {}

    /**
     * Reads the pack, saves its documents and the programme's next version.
     *
     * @return array<string, mixed> the import report
     */
    public function import(Programme $programme, string $zipPath, string $zipName, bool $publish, User $actor): array
    {
        set_time_limit(300);
        $files = $this->files($zipPath);
        try {
            return $this->importFiles($programme, $files, $zipName, $publish, $actor);
        } finally {
            foreach ($files['readable'] as $f) {
                @unlink($f['tmp']);
            }
        }
    }

    /**
     * U4-3: read the pack and show what would change against the published curriculum, without saving anything.
     *
     * @return array<string, mixed>
     */
    public function preview(Programme $programme, string $zipPath, string $zipName): array
    {
        set_time_limit(300);
        $files = $this->files($zipPath);
        try {
            $folders = array_map(fn (array $f) => ['module' => StandardsFolderPack::module($f['name']), 'kind' => StandardsFolderPack::kind($f['name'])] + $f, $files['readable']);
            if (StandardsFolderPack::detect($folders)) {
                $structure = $this->standardFolders->build($programme, $folders, $files['unreadable'], $zipName)['structure'];
            } elseif (UnitStandardPack::detect($files['readable'])) {
                $readable = array_map(fn (array $f) => ['module' => UnitStandardPack::module($f['name']), 'kind' => UnitStandardPack::kind($f['name'])] + $f, $files['readable']);
                $structure = $this->unitStandards->build($programme, $readable, $files['unreadable'], $zipName)['structure'];
            } else {
                $moduleTexts = [];
                foreach ($files['readable'] as $f) {
                    if ($f['module'] !== null && in_array($f['kind'], ['learner_guide', 'practical', 'practical_assessment', 'assessment'], true)) {
                        $moduleTexts[$f['module']][] = $f['text'];
                    }
                }
                $tree = $this->parser->parse($this->curriculumText($files['readable']), $moduleTexts);
                if ($tree['modules'] === []) {
                    throw ValidationException::withMessages(['file' => 'No QCTO modules (KM, PM) were found in this pack. Is it the programme\'s module pack?']);
                }
                $structure = $this->structure($programme, $tree, $files, $zipName);
            }
            if ((array) ($structure['duty_areas'] ?? []) === []) {
                throw ValidationException::withMessages(['file' => 'No topics could be read from this pack.']);
            }

            return $this->context->runAs(null, fn () => CurriculumDiff::compare($programme, $structure), platform: true)
                + ['documents' => count($files['readable']), 'file' => Str::limit($zipName, 120, '')];
        } finally {
            foreach ($files['readable'] as $f) {
                @unlink($f['tmp']);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $files
     * @return array<string, mixed>
     */
    private function importFiles(Programme $programme, array $files, string $zipName, bool $publish, User $actor): array
    {
        // U2-3: a legacy qualification sent as one folder per unit standard (Technical Support, SAQA 78964).
        $folders = array_map(fn (array $f) => ['module' => StandardsFolderPack::module($f['name']), 'kind' => StandardsFolderPack::kind($f['name'])] + $f, $files['readable']);
        if (StandardsFolderPack::detect($folders)) {
            return $this->importStandardFolders($programme, ['readable' => $folders] + $files, $zipName, $publish, $actor);
        }
        // SS-1: a legacy qualification built on unit standards (Systems Support, SAQA 48573) has its own layout.
        if (UnitStandardPack::detect($files['readable'])) {
            return $this->importUnitStandards($programme, $files, $zipName, $publish, $actor);
        }
        $curriculum = $this->curriculumText($files['readable']);
        $moduleTexts = [];
        foreach ($files['readable'] as $f) {
            if ($f['module'] !== null && in_array($f['kind'], ['learner_guide', 'practical', 'practical_assessment', 'assessment'], true)) {
                $moduleTexts[$f['module']][] = $f['text'];
            }
        }
        $tree = $this->parser->parse($curriculum, $moduleTexts);
        if ($tree['modules'] === []) {
            throw ValidationException::withMessages(['file' => 'No QCTO modules (KM, PM) were found in this pack. Is it the programme\'s module pack?']);
        }
        $structure = $this->structure($programme, $tree, $files, $zipName);

        $version = $this->context->runAs(null, function () use ($programme, $files, $structure, $publish, $actor): ProgrammeVersion {
            $this->saveSources($programme, $files['readable']);

            return $this->curriculum->apply($programme, $structure, $publish, $actor, launch: false);
        }, platform: true);
        $report = $this->report($tree, $files, $structure, $version);
        $this->context->runAs(null, fn () => $this->audit->record('programmes.module_pack_imported', $version, null,
            ['programme' => $programme->code, 'file' => Str::limit($zipName, 120, '')] + $report['totals'], $actor), platform: true);

        return $report;
    }

    /**
     * SS-1: modules → unit standards → learning outcomes, with the pack's own modules (M01) and kinds (LG, MG, AG, POE).
     *
     * @param  array<string, mixed>  $files
     * @return array<string, mixed>
     */
    private function importUnitStandards(Programme $programme, array $files, string $zipName, bool $publish, User $actor): array
    {
        $readable = array_map(fn (array $f) => ['module' => UnitStandardPack::module($f['name']), 'kind' => UnitStandardPack::kind($f['name'])] + $f, $files['readable']);
        ['structure' => $structure, 'tree' => $tree] = $this->unitStandards->build($programme, $readable, $files['unreadable'], $zipName);
        if ($tree['modules'] === []) {
            throw ValidationException::withMessages(['file' => 'No unit standards could be read from the learner guides in this pack.']);
        }
        $version = $this->context->runAs(null, function () use ($programme, $readable, $structure, $publish, $actor): ProgrammeVersion {
            $this->saveSources($programme, $readable);

            return $this->curriculum->apply($programme, $structure, $publish, $actor, launch: false);
        }, platform: true);
        $modules = array_map(fn (array $m) => [
            'code' => 'M'.str_pad((string) $m['number'], 2, '0', STR_PAD_LEFT), 'title' => $m['title'], 'credits' => $m['credits'],
            'topics' => count($m['standards']), 'skills' => 0,
            'activities' => array_sum(array_map(fn ($s) => count($s['outcomes']), $m['standards'])),
            'documents' => count(array_filter($readable, fn ($f) => $f['module'] === 'M'.str_pad((string) $m['number'], 2, '0', STR_PAD_LEFT))),
        ], $tree['modules']);
        $report = [
            'version' => $version->number, 'status' => $version->status, 'kind' => 'unit_standards', 'saqa_id' => $tree['saqa_id'],
            'modules' => $modules,
            'totals' => [
                'modules' => count($modules), 'topics' => array_sum(array_column($modules, 'topics')), 'activities' => array_sum(array_column($modules, 'activities')),
                'documents' => count($readable), 'words' => array_sum(array_column($readable, 'words')),
                'duplicates' => count($files['duplicates']), 'credits' => $tree['credits'],
            ],
            'to_confirm' => $structure['to_confirm'],
        ];
        $this->context->runAs(null, fn () => $this->audit->record('programmes.module_pack_imported', $version, null,
            ['programme' => $programme->code, 'file' => Str::limit($zipName, 120, ''), 'kind' => 'unit_standards'] + $report['totals'], $actor), platform: true);

        return $report;
    }

    /**
     * U2-3: skills programmes → unit standards (topics) → sessions (outcomes), from the curriculum outline and each
     * unit standard's folder.
     *
     * @param  array<string, mixed>  $files  readable files already labelled with StandardsFolderPack's modules and kinds
     * @return array<string, mixed>
     */
    private function importStandardFolders(Programme $programme, array $files, string $zipName, bool $publish, User $actor): array
    {
        $readable = $files['readable'];
        ['structure' => $structure, 'tree' => $tree] = $this->standardFolders->build($programme, $readable, $files['unreadable'], $zipName);
        if ($tree['modules'] === []) {
            throw ValidationException::withMessages(['file' => 'No unit standards could be read from the curriculum outline in this pack.']);
        }
        $version = $this->context->runAs(null, function () use ($programme, $readable, $structure, $publish, $actor): ProgrammeVersion {
            $this->saveSources($programme, $readable);

            return $this->curriculum->apply($programme, $structure, $publish, $actor, launch: false);
        }, platform: true);
        $modules = array_map(fn (array $m) => [
            'code' => $m['code'], 'title' => $m['title'], 'credits' => $m['credits'], 'topics' => 1, 'skills' => 0, 'activities' => $m['sessions'],
            'documents' => count(array_filter($readable, fn ($f) => $f['module'] === $m['code'])),
        ], $tree['modules']);
        $report = [
            'version' => $version->number, 'status' => $version->status, 'kind' => 'unit_standard_folders', 'saqa_id' => $tree['saqa_id'],
            'modules' => $modules,
            'totals' => [
                'modules' => count($tree['programmes']), 'topics' => count($modules), 'activities' => array_sum(array_column($modules, 'activities')),
                'documents' => count($readable), 'words' => array_sum(array_column($readable, 'words')),
                'duplicates' => count($files['duplicates']), 'credits' => $tree['credits'],
            ],
            'to_confirm' => $structure['to_confirm'],
        ];
        $this->context->runAs(null, fn () => $this->audit->record('programmes.module_pack_imported', $version, null,
            ['programme' => $programme->code, 'file' => Str::limit($zipName, 120, ''), 'kind' => 'unit_standard_folders'] + $report['totals'], $actor), platform: true);

        return $report;
    }

    /**
     * 16 Dec 2026 (Technical Support pack: "invalid byte sequence for encoding UTF8: 0xe9"): file names and text from
     * Windows tools may be Windows-1252 (or the zip's old DOS code page). The database stores UTF-8 only, so anything
     * else is converted, and NUL bytes (which PostgreSQL refuses) are dropped.
     */
    public static function utf8(string $s): string
    {
        $s = str_replace("\0", '', $s);
        if (mb_check_encoding($s, 'UTF-8')) {
            return $s;
        }
        $converted = mb_convert_encoding($s, 'UTF-8', 'Windows-1252');

        return mb_check_encoding($converted, 'UTF-8') ? $converted : mb_scrub($s, 'UTF-8');
    }

    /**
     * Every document in the zip, read in memory (never unpacked to disk, so no path in the zip can escape).
     *
     * @return array{readable: list<array{name: string, module: string|null, kind: string, ext: string, tmp: string, text: string, sha: string, words: int}>, duplicates: list<string>, unreadable: list<string>, ignored: list<string>}
     */
    public function files(string $zipPath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw ValidationException::withMessages(['file' => 'This .zip file could not be opened.']);
        }
        if ($zip->numFiles > self::MAX_ENTRIES) {
            throw ValidationException::withMessages(['file' => 'The pack has more than '.self::MAX_ENTRIES.' files.']);
        }
        $entries = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false || str_ends_with($stat['name'], '/')) {
                continue;
            }
            $total += (int) $stat['size'];
            if ($total > self::MAX_UNPACKED) {
                throw ValidationException::withMessages(['file' => 'The pack unpacks to more than 500 MB.']);
            }
            $entries[] = ['i' => $i, 'name' => (string) $stat['name']];
        }
        // The shortest name first: synced conflict copies ("…-ThwalaM-LenovoT440p-Office.docx") lose to the original.
        usort($entries, fn ($a, $b) => [mb_strlen(basename($a['name'])), $a['name']] <=> [mb_strlen(basename($b['name'])), $b['name']]);

        $out = ['readable' => [], 'duplicates' => [], 'unreadable' => [], 'ignored' => []];
        $seen = [];
        foreach ($entries as $e) {
            $name = self::utf8($e['name']); // zip names from Windows are often not UTF-8 ("é" as 0xE9)
            $base = basename($name);
            $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
            if (str_starts_with($base, '.') || str_starts_with($base, '~') || str_contains($name, '__MACOSX/')) { // ~$… and ~WRL… are Word's lock and temp files
                continue;
            }
            if (! in_array($ext, self::READABLE, true)) {
                $out['ignored'][] = $name;

                continue;
            }
            $tmp = (string) tempnam(sys_get_temp_dir(), 'pack');
            $stream = $zip->getStream($zip->getNameIndex($e['i']) ?: '');
            if ($stream === false || $tmp === '') {
                $out['unreadable'][] = $name;

                continue;
            }
            file_put_contents($tmp, $stream);
            fclose($stream);
            $text = self::utf8($this->text($tmp, $ext));
            if (mb_strlen(trim($text)) < 50) {
                $out['unreadable'][] = $name;
                @unlink($tmp);

                continue;
            }
            $sha = hash('sha256', $text);
            if (isset($seen[$sha])) {
                $out['duplicates'][] = $name;
                @unlink($tmp);

                continue;
            }
            $seen[$sha] = true;
            $out['readable'][] = ['name' => $name, 'module' => self::module($name), 'kind' => self::kind($name), 'ext' => $ext, 'tmp' => $tmp,
                'text' => $text, 'sha' => $sha, 'words' => str_word_count($text)];
        }
        $zip->close();

        return $out;
    }

    /** The module a document belongs to, from its name or folder: KM-03, PM-02 ("Practical…/Module 2" is PM-02). */
    public static function module(string $path): ?string
    {
        $parts = array_reverse(explode('/', $path));
        foreach ($parts as $part) {
            if (preg_match('/\b(KM|PM|WM)[-_ ]?(\d{1,2})\b/i', $part, $m) === 1) {
                return strtoupper($m[1]).'-'.str_pad($m[2], 2, '0', STR_PAD_LEFT);
            }
        }
        foreach (array_slice($parts, 1) as $part) { // folders only: "Module 12-Learner Guide.docx" is named by its folder
            if (preg_match('/^Module\s*(\d{1,2})$/i', trim($part), $m) === 1) {
                return (stripos($path, 'practical') !== false ? 'PM-' : 'KM-').str_pad($m[1], 2, '0', STR_PAD_LEFT);
            }
        }

        return null;
    }

    public static function kind(string $path): string
    {
        $n = strtolower(basename($path));

        return match (true) {
            str_contains($n, 'memo') => 'memo',
            str_contains($n, 'fisa') => 'fisa',
            str_contains($n, 'summative assessment') => 'assessment',
            str_contains($n, 'facilitator guide') => 'facilitator_guide',
            str_contains($n, 'learner guide') => 'learner_guide',
            str_contains($n, 'workbook') => 'workbook',
            str_contains($n, 'assessment guide') => 'practical_assessment',
            str_contains($n, 'learner manual') => 'practical',
            str_contains($n, 'sp curr') || str_contains($n, 'curriculum') => 'curriculum',
            str_contains($n, 'sp doc') || preg_match('/^sp[-_ ]/', $n) === 1 => 'programme_document',
            str_starts_with($n, 'form ') => 'other',
            preg_match('/\b(pm|wm)[-_ ]?\d/', $n) === 1 || (stripos($path, 'practical') !== false && str_ends_with($n, '.docx')) => 'practical',
            default => 'other',
        };
    }

    /** @param list<array{kind: string, text: string, words: int}> $files */
    private function curriculumText(array $files): string
    {
        foreach (['curriculum', 'programme_document'] as $kind) {
            $found = array_values(array_filter($files, fn ($f) => $f['kind'] === $kind));
            if ($found !== []) {
                usort($found, fn ($a, $b) => $b['words'] <=> $a['words']);

                return $found[0]['text'];
            }
        }

        return '';
    }

    private function text(string $tmp, string $ext): string
    {
        return self::readText($tmp, $ext);
    }

    /** U6-2: below this many words a PDF is taken to be scanned pages, and read with OCR. */
    public const OCR_BELOW_WORDS = 40;

    /** U6-2: at most this many pages of a scanned PDF are read with OCR (about 3 seconds a page). */
    public const OCR_PAGES = 40;

    /**
     * A document's text. U6-2 (Srini, 18 Dec 2026: "import should work the BEST"): an old Word file that antiword can't
     * read is tried with catdoc, and a PDF of scanned pages (no text layer) is read with OCR (pdftoppm + tesseract),
     * so fewer files end up in "Could not read".
     */
    public static function readText(string $tmp, string $ext): string
    {
        if (in_array($ext, ['txt', 'md'], true)) {
            return self::utf8((string) file_get_contents($tmp)); // Notepad files may be Windows-1252
        }
        try {
            if ($ext === 'docx') {
                return CurriculumImport::docxText($tmp);
            }
            if ($ext === 'doc') {
                $r = Process::timeout(60)->run(['antiword', '-w', '0', $tmp]); // antiword writes Latin-1: utf8() converts it
                $text = $r->successful() ? $r->output() : '';
                if (str_word_count($text) < 5) {
                    $c = Process::timeout(60)->run(['catdoc', '-w', '-d', 'utf-8', $tmp]);
                    $text = $c->successful() ? $c->output() : $text;
                }

                return $text;
            }
            $r = Process::timeout(60)->run(['pdftotext', '-layout', '-enc', 'UTF-8', $tmp, '-']);
            $text = $r->successful() ? $r->output() : '';

            return str_word_count($text) < self::OCR_BELOW_WORDS ? (self::ocr($tmp) ?: $text) : $text;
        } catch (Throwable) {
            return '';
        }
    }

    /** OCR of a scanned PDF, page by page; '' when tesseract is not installed or nothing could be read. */
    private static function ocr(string $pdf): string
    {
        if (! Process::run(['sh', '-c', 'command -v tesseract'])->successful()) {
            return '';
        }
        $dir = sys_get_temp_dir().'/ocr-'.bin2hex(random_bytes(6));
        @mkdir($dir);
        try {
            Process::timeout(300)->run(['pdftoppm', '-r', '200', '-gray', '-png', '-l', (string) self::OCR_PAGES, $pdf, "{$dir}/p"]);
            $pages = glob("{$dir}/p*.png") ?: [];
            sort($pages);
            $out = [];
            foreach ($pages as $png) {
                $r = Process::timeout(60)->run(['tesseract', $png, '-', '-l', 'eng']);
                $r->successful() && $out[] = trim($r->output());
            }

            return implode("\n\n", array_filter($out));
        } finally {
            array_map('unlink', glob("{$dir}/*") ?: []);
            @rmdir($dir);
        }
    }

    /**
     * The parsed tree as a programme version: one duty area per module; knowledge topics and practical activities as
     * outcomes, coded with their QCTO codes (PYP-KM03-KT01, PYP-PM02-PA0101).
     *
     * @param  array<string, mixed>  $tree
     * @param  array<string, mixed>  $files
     * @return array<string, mixed>
     */
    private function structure(Programme $programme, array $tree, array $files, string $zipName): array
    {
        $areas = [];
        $confirm = [];
        foreach ($tree['modules'] as $m) {
            $mod = str_replace('-', '', $m['code']);
            $outcomes = [];
            $evidence = [];
            foreach ($m['topics'] as $t) {
                $parts = [$t['title'].($t['weight'] !== null ? " ({$t['weight']}% of the module)" : '').'.'];
                if ($t['elements'] !== []) {
                    $parts[] = 'Topic elements: '.implode('; ', array_map(fn ($e) => "{$e['code']} {$e['text']}", $t['elements'])).'.';
                }
                if ($t['criteria'] !== []) {
                    $parts[] = 'Assessment criteria: '.implode('; ', array_map(fn ($c) => "{$c['code']} {$c['text']}", $t['criteria'])).'.';
                }
                $outcomes[] = ['code' => "{$programme->prefix}-{$mod}-{$t['code']}", 'statement' => implode(' ', $parts), 'plain_words' => Str::limit($t['title'], 250, '')];
            }
            foreach ($m['skills'] as $s) {
                foreach ($s['activities'] as $a) {
                    $outcomes[] = ['code' => "{$programme->prefix}-{$mod}-{$a['code']}", 'statement' => "{$a['text']} ({$s['code']}: {$s['title']})", 'plain_words' => Str::limit($s['title'], 250, '')];
                }
                if ($s['activities'] === []) {
                    $outcomes[] = ['code' => "{$programme->prefix}-{$mod}-{$s['code']}", 'statement' => $s['title'], 'plain_words' => Str::limit($s['title'], 250, '')];
                }
                foreach ($s['criteria'] as $c) {
                    $evidence[] = ['description' => "{$s['code']} {$c['code']}: {$c['text']}", 'type' => 'observation'];
                }
                if ($s['criteria'] === []) {
                    $confirm[] = "{$m['code']} {$s['code']} has no assessment criteria in the pack.";
                }
            }
            if ($m['kind'] === 'KM') {
                $evidence[] = ['description' => "{$m['code']} summative assessment, marked against the memo", 'type' => 'record'];
            }
            // U6-2: a workplace module with no activities in the pack is the workplace experience itself: one outcome,
            // evidenced by the workplace logbook and the mentor's observation, so nothing shows as "missing".
            if ($outcomes === [] && $m['kind'] === 'WM') {
                $outcomes[] = ['code' => "{$programme->prefix}-{$mod}-WE01", 'statement' => "Workplace experience: {$m['title']}. Done at the workplace, recorded in the workplace logbook and signed off by the workplace mentor.",
                    'plain_words' => Str::limit("Workplace experience: {$m['title']}", 250, '')];
                $evidence[] = ['description' => "{$m['code']} workplace logbook, signed by the workplace mentor", 'type' => 'record'];
                $evidence[] = ['description' => "{$m['code']} mentor's observation checklist", 'type' => 'observation'];
            }
            if ($outcomes === []) {
                $confirm[] = "{$m['code']} {$m['title']}: no topics or activities could be read.";

                continue;
            }
            $areas[] = ['title' => Str::limit(trim("{$m['code']} {$m['title']}"), 200, ''), 'credits' => $m['credits'], 'outcomes' => $outcomes, 'evidence' => $evidence];
        }
        $have = array_unique(array_filter(array_map(fn ($f) => $f['module'] !== null && $f['kind'] !== 'other' ? $f['module'] : null, $files['readable'])));
        foreach ($tree['modules'] as $m) {
            if (! in_array($m['code'], $have, true)) {
                $confirm[] = "{$m['code']} {$m['title']}: no module documents in the pack (learner guide or practical).";
            }
        }
        foreach ($files['unreadable'] as $name) {
            $confirm[] = 'Could not read '.basename($name).(str_ends_with(strtolower($name), '.doc') ? ' (old Word format: open it in Word, save it as .docx and add it in the Pack check).' : ' (add a readable copy in the Pack check).');
        }
        $sp = preg_match('/SP[-_ ]?(\d{6})/i', $zipName, $mm) === 1 ? "SP-{$mm[1]}" : null;

        return [
            'summary' => Str::limit($tree['purpose'], 1000, ''),
            'purpose' => Str::limit($tree['purpose'], 2000, ''),
            'occupations' => $tree['occupations'],
            'qualifications' => [['kind' => 'skills programme', 'title' => Str::limit($programme->title.($sp ? " ({$sp})" : ''), 200, ''), 'saqa_id' => null,
                'nqf_level' => $tree['nqf_level'], 'credits' => $tree['credits'], 'source_text' => 'From the module pack '.Str::limit($zipName, 120, '')]],
            'duty_areas' => $areas,
            'to_confirm' => array_slice(array_values(array_unique($confirm)), 0, 50),
            'file' => Str::limit($zipName, 200, ''),
            'pack' => $tree,
        ];
    }

    /**
     * Replaces the programme's source documents with the pack's.
     *
     * @param  list<array{name: string, module: string|null, kind: string, ext: string, tmp: string, text: string, sha: string, words: int}>  $files
     */
    private function saveSources(Programme $programme, array $files): void
    {
        $disk = Storage::disk('local');
        $old = ProgrammeSource::query()->where('programme_id', $programme->id)->pluck('path')->filter()->all();
        DB::transaction(function () use ($programme, $files, $disk): void {
            ProgrammeSource::query()->where('programme_id', $programme->id)->delete();
            foreach ($files as $f) {
                $path = "programme-sources/{$programme->id}/{$f['sha']}.{$f['ext']}";
                $disk->put($path, (string) file_get_contents($f['tmp']));
                ProgrammeSource::query()->create(['programme_id' => $programme->id, 'module' => $f['module'], 'kind' => $f['kind'],
                    'filename' => Str::limit(basename($f['name']), 250, ''), 'path' => $path, 'sha256' => $f['sha'], 'words' => $f['words'], 'text' => $f['text']]);
            }
        });
        $kept = array_map(fn ($f) => "programme-sources/{$programme->id}/{$f['sha']}.{$f['ext']}", $files);
        foreach (array_diff($old, $kept) as $gone) {
            $disk->delete((string) $gone);
        }
    }

    /**
     * @param  array<string, mixed>  $tree
     * @param  array<string, mixed>  $files
     * @param  array<string, mixed>  $structure
     * @return array<string, mixed>
     */
    private function report(array $tree, array $files, array $structure, ProgrammeVersion $version): array
    {
        $modules = array_map(fn (array $m) => [
            'code' => $m['code'], 'title' => $m['title'], 'credits' => $m['credits'],
            'topics' => count($m['topics']), 'skills' => count($m['skills']),
            'activities' => array_sum(array_map(fn ($s) => count($s['activities']), $m['skills'])),
            'documents' => count(array_filter($files['readable'], fn ($f) => $f['module'] === $m['code'])),
        ], $tree['modules']);

        return [
            'version' => $version->number, 'status' => $version->status,
            'modules' => $modules,
            'totals' => [
                'modules' => count($modules), 'topics' => array_sum(array_column($modules, 'topics')), 'activities' => array_sum(array_column($modules, 'activities')),
                'documents' => count($files['readable']), 'words' => array_sum(array_column($files['readable'], 'words')),
                'duplicates' => count($files['duplicates']), 'credits' => $tree['credits'],
            ],
            'to_confirm' => $structure['to_confirm'],
        ];
    }
}
