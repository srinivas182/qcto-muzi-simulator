<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Audit\AuditLogger;
use App\Models\Activity;
use App\Models\ContentComment;
use App\Models\SimulatorReview;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sprint V1: subject experts validate each published simulator. They play it, report problems at the exact step
 * (with a picture of what they saw, if they choose), and then validate it or ask for changes. Only the expert can
 * validate: it records their name, and the same "reviewed by" sign-off the studios use, on the live simulator.
 *
 * A simulator's status:
 *  - not_reviewed: nobody has looked yet;
 *  - in_review: reports are open, or the simulator changed after it was validated;
 *  - changes: the expert asked for changes;
 *  - validated: the expert validated this version of it.
 */
final class SimulatorReviews
{
    public const STATUSES = ['not_reviewed', 'in_review', 'changes', 'validated'];

    /** A picture of the view: JPEG, at most 1.5 MB once decoded. */
    private const SHOT_BYTES = 1_572_864;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Each simulator's status and open reports.
     *
     * @param  Collection<int, Activity>  $sims
     * @return array<string, array{status: string, by: string|null, at: string|null, open: int}>
     */
    public function statuses(Collection $sims): array
    {
        $ids = $sims->pluck('id')->all();
        $rows = SimulatorReview::query()->whereIn('activity_id', $ids)->get()->keyBy('activity_id');
        $open = ContentComment::query()->where('subject_type', 'activity')->whereIn('subject_id', $ids)->whereNull('resolved_at')
            ->selectRaw('subject_id, count(*) as n')->groupBy('subject_id')->pluck('n', 'subject_id');
        $out = [];
        foreach ($sims as $a) {
            $out[$a->id] = $this->statusOf($a, $rows->get($a->id), (int) ($open[$a->id] ?? 0));
        }

        return $out;
    }

    /** @return array{status: string, by: string|null, at: string|null, open: int} */
    public function status(Activity $a): array
    {
        $open = ContentComment::query()->where('subject_type', 'activity')->where('subject_id', $a->id)->whereNull('resolved_at')->count();

        return $this->statusOf($a, SimulatorReview::query()->find($a->id), $open);
    }

    /** A problem the reviewer found, at a step (or the whole simulator), with an optional picture of the view. */
    public function report(Activity $a, ?string $step, string $body, ?string $shot, User $actor): ContentComment
    {
        $this->mustBeSimulator($a);
        if ($step !== null && ! in_array($step, array_column((array) ($a->content['steps'] ?? []), 'id'), true)) {
            throw ValidationException::withMessages(['step' => 'That step is not in this simulator.']);
        }
        $path = $shot !== null ? $this->storeShot($shot) : null;

        return DB::transaction(function () use ($a, $step, $body, $path, $actor): ContentComment {
            $c = ContentComment::query()->create([
                'subject_type' => 'activity', 'subject_id' => $a->id, 'ref' => $step !== null ? "step:{$step}" : null,
                'body' => $body, 'author_id' => $actor->id, 'author_name' => $actor->name, 'shot' => $path,
            ]);
            $row = SimulatorReview::query()->find($a->id);
            // A new report reopens a validated simulator; "changes asked" stays until the expert decides again.
            if ($row === null || $row->status === SimulatorReview::VALIDATED) {
                SimulatorReview::query()->updateOrCreate(['activity_id' => $a->id], ['status' => SimulatorReview::IN_REVIEW, 'content_version' => $a->content_version]);
            }
            $this->audit->record('simulators.reported', $a, null, ['step' => $step], $actor);

            return $c;
        });
    }

    /** The expert validates this version: no open reports allowed. Writes the studio's "reviewed by" sign-off too. */
    public function validate(Activity $a, User $actor): void
    {
        $this->mustBeSimulator($a);
        if ($this->status($a)['open'] > 0) {
            throw ValidationException::withMessages(['validate' => 'Resolve the open reports first, or ask for changes.']);
        }
        DB::transaction(function () use ($a, $actor): void {
            $signed = ['by' => $actor->name, 'at' => now()->toIso8601String()];
            $content = (array) $a->content;
            $content['review'] = ['en' => $signed] + (array) ($content['review'] ?? []);
            $a->forceFill(['content' => $content]);
            if ($a->draft !== null && ! empty($a->draft['live'])) {
                $a->forceFill(['draft' => null]); // the pilot's review copy of the live version: validated, so no longer waiting
            } elseif ($a->draft !== null) {
                $draft = (array) $a->draft;
                $draft['review'] = ['en' => $signed] + (array) ($draft['review'] ?? []);
                $a->forceFill(['draft' => $draft]);
            }
            $a->save();
            SimulatorReview::query()->updateOrCreate(['activity_id' => $a->id], [
                'status' => SimulatorReview::VALIDATED, 'content_version' => $a->content_version,
                'by_id' => $actor->id, 'by_name' => $actor->name, 'decided_at' => now(), 'note' => null,
            ]);
            $this->audit->record('simulators.validated', $a, null, ['content_version' => $a->content_version], $actor);
        });
    }

    /** The expert sends it back to MCS with the open reports (and a note, if any). */
    public function requestChanges(Activity $a, ?string $note, User $actor): void
    {
        $this->mustBeSimulator($a);
        if ($this->status($a)['open'] === 0 && ($note === null || $note === '')) {
            throw ValidationException::withMessages(['note' => 'Say what needs to change, or report it at the step.']);
        }
        SimulatorReview::query()->updateOrCreate(['activity_id' => $a->id], [
            'status' => SimulatorReview::CHANGES, 'content_version' => $a->content_version,
            'by_id' => $actor->id, 'by_name' => $actor->name, 'decided_at' => now(), 'note' => $note,
        ]);
        $this->audit->record('simulators.changes_requested', $a, null, [], $actor);
    }

    /** The stored picture, for HQ content staff. */
    public function shotPath(ContentComment $c): ?string
    {
        return $c->shot !== null && Storage::disk('local')->exists($c->shot) ? Storage::disk('local')->path($c->shot) : null;
    }

    /** @return array{status: string, by: string|null, at: string|null, open: int} */
    private function statusOf(Activity $a, ?SimulatorReview $row, int $open): array
    {
        $signed = $a->content['review']['en'] ?? null;
        $status = match (true) {
            $row?->status === SimulatorReview::CHANGES => 'changes',
            $row?->status === SimulatorReview::VALIDATED && $row->content_version === $a->content_version && $open === 0 => 'validated',
            $row !== null || $open > 0 => 'in_review',
            // Signed off in the studio before V1 (no review row): that sign-off counts.
            isset($signed['by']) => 'validated',
            default => 'not_reviewed',
        };
        $by = $row !== null ? $row->by_name : null;
        $at = $row?->decided_at?->toIso8601String();
        if ($by === null && is_array($signed)) {
            [$by, $at] = [$signed['by'] ?? null, $signed['at'] ?? null];
        }

        return ['status' => $status, 'by' => in_array($status, ['validated', 'changes'], true) ? $by : null, 'at' => in_array($status, ['validated', 'changes'], true) ? $at : null, 'open' => $open];
    }

    private function mustBeSimulator(Activity $a): void
    {
        abort_if($a->kind !== Activity::SCENARIO || $a->status !== Activity::PUBLISHED, 404);
    }

    /** A JPEG or PNG data URL from the reviewer's screen, kept privately. Anything else is refused. */
    private function storeShot(string $dataUrl): string
    {
        if (preg_match('#^data:image/(jpeg|png);base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m) !== 1) {
            throw ValidationException::withMessages(['shot' => 'The picture must be a JPEG or PNG.']);
        }
        $bytes = base64_decode($m[2], true);
        $isImage = $bytes !== false && (str_starts_with($bytes, "\xFF\xD8\xFF") || str_starts_with($bytes, "\x89PNG"));
        if (! $isImage || strlen($bytes) > self::SHOT_BYTES) {
            throw ValidationException::withMessages(['shot' => 'The picture is not a valid image, or it is larger than 1.5 MB.']);
        }
        $path = 'review-shots/'.Str::uuid()->toString().($m[1] === 'png' ? '.png' : '.jpg');
        Storage::disk('local')->put($path, $bytes);

        return $path;
    }
}
