<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Models\ClassTask;
use App\Models\Programme;
use App\Models\ProgrammeSource;
use App\Models\ProgrammeVersion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * U6-2 (Srini, 18 Dec 2026): "HQ should feel it's so easy to import the QCTO curriculum docs". After an import, HQ sees
 * per module which of the documents everything is built from were found (learner guide, workbook, practical, summative
 * assessment, memo) and how many outcomes have class tasks, and can add or replace one document on its own, without
 * importing the whole pack again. Adding a document makes the module's class tasks be read again, so "Enrich" (Generate
 * missing) builds what the new material now covers. Nothing an expert edited is ever replaced.
 */
final class PackCheck
{
    /** The documents a module's lessons, simulators and assessments are built from. */
    public const KINDS = ['learner_guide', 'workbook', 'practical', 'assessment', 'memo'];

    /** Kinds HQ can choose when adding one document. */
    public const UPLOAD_KINDS = ['learner_guide', 'workbook', 'facilitator_guide', 'practical', 'practical_assessment', 'assessment', 'memo', 'other'];

    public const MAX_KB = 51200; // 50 MB for one document

    /**
     * @return array{modules: list<array{module: string, title: string, outcomes: int, tasks: int, none: int, documents: array<string, int>, files: list<array{filename: string, kind: string, words: int}>}>, other: list<array{filename: string, kind: string, words: int}>}
     */
    public function for(Programme $programme): array
    {
        $version = $programme->published()->first();
        $modules = [];
        if ($version instanceof ProgrammeVersion) {
            $rows = DB::table('outcomes')->join('duty_areas', 'duty_areas.id', '=', 'outcomes.duty_area_id')->where('outcomes.programme_version_id', $version->id)
                ->orderBy('duty_areas.number')->orderBy('outcomes.position')->get(['outcomes.code', 'duty_areas.title']);
            foreach ($rows as $r) {
                $m = SourceExcerpts::locate((string) $r->code)['module'];
                if ($m === null) {
                    continue;
                }
                $modules[$m] ??= ['module' => $m, 'title' => trim((string) preg_replace('/^(?:(?:KM|PM|WM)-?\d{2}|US\s?\d{4,6})\s*/', '', (string) $r->title)), 'codes' => []];
                $modules[$m]['codes'][] = (string) $r->code;
            }
        }
        $sources = ProgrammeSource::query()->where('programme_id', $programme->id)->orderBy('filename')->get(['filename', 'kind', 'module', 'words']);
        $tasks = ClassTask::query()->where('programme_id', $programme->id)->get(['outcome_code', 'tasks']);
        $file = fn (ProgrammeSource $s) => ['filename' => $s->filename, 'kind' => $s->kind, 'words' => (int) $s->words];
        $out = [];
        foreach ($modules as $m => $mod) {
            $mine = $sources->where('module', $m);
            $read = $tasks->whereIn('outcome_code', $mod['codes']);
            $out[] = [
                'module' => $m, 'title' => $mod['title'], 'outcomes' => count($mod['codes']),
                'tasks' => $read->filter(fn (ClassTask $t) => $t->tasks !== [])->count(), 'none' => $read->filter(fn (ClassTask $t) => $t->tasks === [])->count(),
                'documents' => array_combine(self::KINDS, array_map(fn (string $k) => $mine->where('kind', $k)->count(), self::KINDS)),
                'files' => $mine->map($file)->values()->all(),
            ];
        }

        return ['modules' => $out, 'other' => $sources->whereNull('module')->map($file)->values()->all()];
    }

    /**
     * Adds one document to a module (or replaces the one with the same name), and has the module's class tasks read
     * again from the new material.
     *
     * @return array{filename: string, kind: string, module: string|null, words: int}
     */
    public function add(Programme $programme, UploadedFile $upload, ?string $module, ?string $kind): array
    {
        $name = Str::limit(basename((string) $upload->getClientOriginalName()), 250, '');
        $ext = strtolower((string) $upload->getClientOriginalExtension());
        if (! in_array($ext, ['docx', 'doc', 'pdf', 'txt', 'md'], true)) {
            throw ValidationException::withMessages(['file' => 'Add a Word (.docx or .doc), PDF or text file.']);
        }
        $text = trim(ModulePack::utf8(ModulePack::readText((string) $upload->getRealPath(), $ext)));
        if (str_word_count($text) < 20) {
            throw ValidationException::withMessages(['file' => "Could not read {$name}. If it is a scan, try a clearer copy; if it is an old Word file, save it as .docx."]);
        }
        $module = $module !== null && preg_match('/^(?:(?:KM|PM|WM)-\d{2}|M\d{2}|US\d{4,6})$/', $module) === 1 ? $module : (ModulePack::module($name) ?? StandardsFolderPack::module($name));
        $kind = in_array($kind, self::UPLOAD_KINDS, true) ? $kind : ModulePack::kind($name);
        $sha = hash_file('sha256', (string) $upload->getRealPath()) ?: hash('sha256', $text);
        $path = "programme-sources/{$programme->id}/{$sha}.{$ext}";
        Storage::disk('local')->put($path, (string) file_get_contents((string) $upload->getRealPath()));
        DB::transaction(function () use ($programme, $name, $module, $kind, $path, $sha, $text): void {
            ProgrammeSource::query()->where('programme_id', $programme->id)->where(fn ($q) => $q->where('filename', $name)->orWhere('sha256', $sha))->delete();
            ProgrammeSource::query()->create(['programme_id' => $programme->id, 'module' => $module, 'kind' => $kind, 'filename' => $name, 'path' => $path,
                'sha256' => $sha, 'words' => str_word_count($text), 'text' => $text]);
            // The module's class tasks are read again from the new material on the next build ("Enrich").
            ClassTask::query()->where('programme_id', $programme->id)->get()
                ->filter(fn (ClassTask $t) => $module === null || SourceExcerpts::locate($t->outcome_code)['module'] === $module || $t->tasks === [])
                ->each(fn (ClassTask $t) => $t->delete());
        });

        return ['filename' => $name, 'kind' => $kind, 'module' => $module, 'words' => str_word_count($text)];
    }
}
