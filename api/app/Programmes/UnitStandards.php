<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Audit\AuditLogger;
use App\Models\Programme;
use App\Models\UnitStandard;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** SF-4a-2: HQ keeps each legacy programme's unit standards; the SETA's SoR and transcript sheets list them. */
final class UnitStandards
{
    public const KINDS = ['fundamental', 'core', 'elective'];

    /** The transcript has room for this many unit standards per learner. */
    public const TRANSCRIPT_MAX = 36;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return list<array{saqa_id: string, title: string, nqf_level: int, credits: int, kind: string}> */
    public function for(Programme $programme): array
    {
        return UnitStandard::query()->where('programme_id', $programme->id)->orderBy('position')->get()
            ->map(fn (UnitStandard $u) => ['saqa_id' => $u->saqa_id, 'title' => $u->title, 'nqf_level' => $u->nqf_level, 'credits' => $u->credits, 'kind' => $u->kind])->all();
    }

    /**
     * Replace the list (order kept).
     *
     * @param  list<array{saqa_id: string, title: string, nqf_level: int, credits: int, kind?: string|null}>  $rows
     * @return list<array{saqa_id: string, title: string, nqf_level: int, credits: int, kind: string}>
     */
    public function replace(Programme $programme, array $rows, User $actor): array
    {
        $ids = array_map(fn (array $r) => trim($r['saqa_id']), $rows);
        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['rows' => 'A unit standard is listed twice.']);
        }
        $before = $this->for($programme);
        DB::transaction(function () use ($programme, $rows): void {
            UnitStandard::query()->where('programme_id', $programme->id)->delete();
            foreach ($rows as $i => $r) {
                UnitStandard::query()->create(['programme_id' => $programme->id, 'position' => $i + 1, 'saqa_id' => trim($r['saqa_id']), 'title' => trim($r['title']),
                    'nqf_level' => $r['nqf_level'], 'credits' => $r['credits'], 'kind' => $r['kind'] ?? 'core']);
            }
        });
        $after = $this->for($programme);
        $this->audit->record('programmes.unit_standards_changed', $programme, ['before' => count($before), 'after' => count($after)], ['credits' => array_sum(array_column($after, 'credits'))], $actor);

        return $after;
    }

    /**
     * Read a pasted list: one unit standard a line, "SAQA ID, title, level, credits" separated by tabs (from Excel or
     * the SAQA site), "|" or ";". Lines that do not start with a number (headings) are skipped.
     *
     * @return array{rows: list<array{saqa_id: string, title: string, nqf_level: int, credits: int, kind: string}>, skipped: list<string>}
     */
    public static function parse(string $text): array
    {
        $rows = [];
        $skipped = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_values(array_filter(array_map('trim', preg_split('/\t|\||;/', $line) ?: []), fn (string $p) => $p !== ''));
            $nums = array_values(array_filter($parts, fn (string $p) => preg_match('/^\d{1,3}$/', $p) === 1));
            if (count($parts) < 4 || preg_match('/^\d{3,6}$/', $parts[0]) !== 1 || count($nums) < 2) {
                $skipped[] = $line;

                continue;
            }
            $credits = (int) array_pop($parts);
            $level = (int) array_pop($parts);
            $saqa = array_shift($parts);
            $kind = 'core';
            if (count($parts) > 1 && in_array(mb_strtolower(end($parts)), self::KINDS, true)) {
                $kind = mb_strtolower((string) array_pop($parts));
            }
            $rows[] = ['saqa_id' => $saqa, 'title' => implode(' ', $parts), 'nqf_level' => $level, 'credits' => $credits, 'kind' => $kind];
        }

        return ['rows' => $rows, 'skipped' => $skipped];
    }
}
