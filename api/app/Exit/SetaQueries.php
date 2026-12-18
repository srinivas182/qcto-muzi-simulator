<?php

declare(strict_types=1);

namespace App\Exit;

use App\Apply\ApplyId;
use App\Audit\AuditLogger;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\SetaQuery;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * U7-5b: the SETA query tracker. Each correction the SETA (or QCTO) asks for is logged against a class or a learner,
 * given an owner and a due date, and closed only with a note of what was done (and the evidence file, if any).
 * An open query on a learner blocks their exit.
 */
final class SetaQueries
{
    public function __construct(private readonly AuditLogger $audit, private readonly ApplyId $files) {}

    /** @param array{cohort_id?: string|null, enrolment_id?: string|null, project_id?: string|null, summary: string, owner_id?: string|null, due_on?: string|null, raised_on?: string|null} $data */
    public function open(array $data, User $actor): SetaQuery
    {
        $enrolment = isset($data['enrolment_id']) ? Enrolment::query()->findOrFail($data['enrolment_id']) : null;
        $cohort = $enrolment !== null ? $enrolment->cohort : (isset($data['cohort_id']) ? Cohort::query()->findOrFail($data['cohort_id']) : null);
        if ($cohort === null && ! isset($data['project_id'])) {
            throw ValidationException::withMessages(['cohort_id' => 'Choose the class or learner the query is about.']);
        }
        if (isset($data['owner_id']) && ! User::query()->whereKey($data['owner_id'])->exists()) {
            throw ValidationException::withMessages(['owner_id' => 'Choose someone on your team.']);
        }
        $q = SetaQuery::query()->create([
            'project_id' => $data['project_id'] ?? $cohort?->project_id, 'cohort_id' => $cohort?->id, 'enrolment_id' => $enrolment?->id,
            'raised_on' => $data['raised_on'] ?? today()->toDateString(), 'summary' => mb_substr(trim($data['summary']), 0, 1000),
            'owner_id' => $data['owner_id'] ?? null, 'due_on' => $data['due_on'] ?? null, 'created_by' => $actor->id,
        ]);
        $this->audit->record('seta_query.opened', $q, null, ['cohort' => $q->cohort_id, 'learner' => $q->enrolment_id !== null], $actor);

        return $q;
    }

    public function close(SetaQuery $q, string $note, ?UploadedFile $evidence, User $actor): SetaQuery
    {
        if ($q->status === 'closed') {
            throw ValidationException::withMessages(['status' => 'This query is already closed.']);
        }
        if (mb_strlen(trim($note)) < 5) {
            throw ValidationException::withMessages(['closing_note' => 'Say what was done to close the query.']);
        }
        $q->update(['status' => 'closed', 'closed_on' => today()->toDateString(), 'closing_note' => mb_substr(trim($note), 0, 1000),
            'evidence_path' => $evidence !== null ? $this->files->store($evidence, 'seta-queries') : null]);
        $this->audit->record('seta_query.closed', $q, null, ['evidence' => $evidence !== null], $actor);

        return $q;
    }

    /**
     * @param  array{cohort_id?: string|null, status?: string|null}  $filters
     * @return list<array<string, mixed>>
     */
    public function list(array $filters): array
    {
        return SetaQuery::query()->with(['owner', 'enrolment.learner', 'cohort'])
            ->when($filters['cohort_id'] ?? null, fn ($q, $c) => $q->where('cohort_id', $c))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->orderByRaw("status = 'closed'")->orderBy('due_on')->orderByDesc('raised_on')->limit(200)->get()
            ->map(fn (SetaQuery $q) => [
                'id' => $q->id, 'summary' => $q->summary, 'status' => $q->status, 'raised_on' => $q->raised_on->toDateString(), 'due_on' => $q->due_on?->toDateString(),
                'late' => $q->status === 'open' && $q->due_on !== null && $q->due_on->lt(today()),
                'owner' => $q->owner?->name, 'owner_id' => $q->owner_id, 'class' => $q->cohort?->name, 'cohort_id' => $q->cohort_id,
                'learner' => $q->enrolment?->learner->fullName(), 'enrolment_id' => $q->enrolment_id,
                'closed_on' => $q->closed_on?->toDateString(), 'closing_note' => $q->closing_note, 'evidence' => $q->evidence_path !== null,
            ])->values()->all();
    }
}
