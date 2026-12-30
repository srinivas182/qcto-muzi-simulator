<?php

declare(strict_types=1);

namespace App\Attendance;

use App\Audit\AuditLogger;
use App\Documents\SigningEvidence;
use App\Learning\LearnerNotices;
use App\Models\AssessmentTask;
use App\Models\AttendanceMark;
use App\Models\AttendanceSession;
use App\Models\DutyArea;
use App\Models\PracticalChecklistItem;
use App\Models\PracticalPhoto;
use App\Models\PracticalRecord;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * PE-1a (approved by Srini, 25 Dec 2026): the facilitator records each present learner's real work in the live class.
 * Rules against misuse: only while the register is on (or up to 2 hours after the class), only learners present today,
 * a photo of the work for "done", and every capture keeps GPS, IP, device, server time and who. Anything doubtful is
 * flagged for the assessor rather than refused, so a weak GPS signal never blocks a real class.
 */
final class PracticalEvidence
{
    public const AFTER_CLASS_HOURS = 2;

    public const BEFORE_CLASS_MINUTES = 15;

    public const PHOTO_BYTES = 400 * 1024;

    public const PHOTOS_PER_RECORD = 3;

    /** A camera photo older than this when it reaches us was probably not taken now (for example from the gallery). */
    public const PHOTO_FRESH_MINUTES = 15;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * The live practical tasks of this class's programme, each with its checklist (copied from the curriculum) and the
     * academy's own items on top (PE-2b). `mine`: this person may remove that item.
     *
     * @return list<array{id: string, code: string, title: string, items: list<mixed>, academy: list<array{id: string, item: string, by: string|null, mine: bool}>}>
     */
    public static function tasks(AttendanceSession $session, ?User $viewer = null): array
    {
        $version = $session->cohort->programme_version_id;
        $tasks = AssessmentTask::query()->where('programme_version_id', $version)->where('component', 'practical')->where('kind', 'observation')
            ->where('status', 'published')->orderBy('position')->get();
        $extra = PracticalChecklistItem::query()->with('adder:id,name')->whereIn('assessment_task_id', $tasks->pluck('id'))->whereNull('removed_at')
            ->orderBy('created_at')->get()->groupBy('assessment_task_id');

        $used = PracticalRecord::query()->whereIn('assessment_task_id', $tasks->whereNotNull('tenant_id')->pluck('id'))->distinct()->pluck('assessment_task_id')->flip();

        return $tasks->map(fn (AssessmentTask $t) => ['id' => $t->id, 'code' => $t->code, 'title' => $t->title, 'items' => array_values((array) ($t->settings['items'] ?? [])),
            // PE-2c: a task of the academy's own (not in the curriculum), where it came from, and who may change it.
            'own' => $t->tenant_id !== null, 'module' => $t->settings['source']['module'] ?? null, 'centre' => $t->tenant_id !== null ? ($t->settings['source']['centre'] ?? null) : null,
            'editable' => $t->tenant_id !== null && $viewer !== null && ($t->created_by === $viewer->id || $viewer->hasPermission('staff.manage')), 'used' => $used->has($t->id),
            'academy' => ($extra[$t->id] ?? collect())->map(fn (PracticalChecklistItem $x) => ['id' => $x->id, 'item' => $x->item, 'by' => $x->adder?->name,
                'mine' => $viewer !== null && ($x->added_by === $viewer->id || $viewer->hasPermission('staff.manage'))])->values()->all(),
        ])->values()->all();
    }

    /**
     * PE-2c (Srini, 28 Dec 2026): a facilitator, TP or TC adds a practical task of the academy's own, filed under one of
     * the programme's modules or duty areas. The whole academy sees it (with the centre it came from); it is never
     * required, so it never counts for QCTO readiness. It becomes today's task.
     *
     * @param  list<string>  $items
     */
    public function createTask(AttendanceSession $session, string $title, string $module, array $items, User $by): AssessmentTask
    {
        $version = $session->cohort->programme_version_id;
        $modules = DutyArea::query()->where('programme_version_id', $version)->pluck('title')->all();
        if (! in_array($module, $modules, true)) {
            throw ValidationException::withMessages(['module' => 'Choose a module of this class\'s programme.']);
        }
        $title = trim(preg_replace('/\s+/', ' ', $title) ?? '');
        $items = self::cleanItems($items);
        $mine = AssessmentTask::query()->where('programme_version_id', $version)->whereNotNull('tenant_id');
        if ((clone $mine)->where('status', 'published')->whereRaw('lower(title) = ?', [mb_strtolower($title)])->exists()) {
            throw ValidationException::withMessages(['title' => 'Your academy already has a practical task with this name.']);
        }
        if ((clone $mine)->where('status', 'published')->count() >= 50) {
            throw ValidationException::withMessages(['title' => 'Up to 50 academy tasks per programme. Retire one you no longer use.']);
        }
        $tenant = (string) $session->tenant_id;
        $task = DB::transaction(function () use ($version, $title, $module, $items, $by, $session, $tenant): AssessmentTask {
            $n = (int) AssessmentTask::query()->where('programme_version_id', $version)->where('tenant_id', $tenant)->count() + 1;
            $task = AssessmentTask::query()->create([
                'programme_version_id' => $version, 'tenant_id' => $tenant, 'created_by' => $by->id,
                'code' => self::ownCode($tenant, $n), 'title' => mb_substr($title, 0, 190),
                'component' => 'practical', 'kind' => 'observation', 'required' => false, 'status' => 'published', 'published_at' => now(),
                'position' => (int) AssessmentTask::query()->where('programme_version_id', $version)->max('position') + 1,
                'settings' => ['items' => $items, 'source' => ['from' => 'academy', 'module' => $module, 'centre' => $session->centre?->name, 'by' => $by->name]],
                'content' => [], 'content_version' => 1,
            ]);
            $session->update(['practical_task_id' => $task->id]);

            return $task;
        });
        $this->audit->record('practical.academy_task_added', $task, null, ['title' => $task->title, 'module' => $module, 'items' => count($items)], $by);

        return $task;
    }

    /**
     * The code of an academy's own task, unique across academies (codes are unique per programme version, and an
     * academy cannot see another academy's tasks to avoid them). 31 Dec 2026, live story run: the first 4 characters of
     * a tenant id are its creation time, so two academies made in the same weeks got the same codes and the second
     * academy's first task failed. The random end of the id is used instead, with a random tail if it is ever taken.
     */
    private static function ownCode(string $tenant, int $n): string
    {
        $code = sprintf('AC-%s-%02d', strtoupper(substr(str_replace('-', '', $tenant), -6)), $n);
        $taken = DB::table('assessment_tasks')->where('code', $code)->exists(); // only this academy's and curriculum rows are visible (RLS)

        return $taken ? $code.'-'.strtoupper(Str::random(4)) : $code;
    }

    /**
     * PE-2c: whoever made it, or an academy manager, changes it. Once work is recorded against it, items can only be
     * added at the end (records ticked against the earlier items must keep their meaning).
     *
     * @param  list<string>  $items
     */
    public function editTask(AssessmentTask $task, string $title, array $items, User $by): AssessmentTask
    {
        $this->mayChange($task, $by);
        $items = self::cleanItems($items);
        $before = array_values((array) ($task->settings['items'] ?? []));
        if (PracticalRecord::query()->where('assessment_task_id', $task->id)->exists() && array_slice($items, 0, count($before)) !== $before) {
            throw ValidationException::withMessages(['items' => 'Work is already recorded against this task: you can add items at the end, not change or remove earlier ones.']);
        }
        $task->update(['title' => mb_substr(trim(preg_replace('/\s+/', ' ', $title) ?? ''), 0, 190), 'settings' => ['items' => $items] + $task->settings]);
        $this->audit->record('practical.academy_task_changed', $task, null, ['items' => count($items)], $by);

        return $task;
    }

    /** PE-2c: a task no longer used leaves the list; its records and sign-offs stay. */
    public function retireTask(AssessmentTask $task, User $by): void
    {
        $this->mayChange($task, $by);
        $task->update(['status' => 'retired']);
        AttendanceSession::query()->where('practical_task_id', $task->id)->whereNull('closed_at')->update(['practical_task_id' => null]);
        $this->audit->record('practical.academy_task_retired', $task, null, [], $by);
    }

    private function mayChange(AssessmentTask $task, User $by): void
    {
        if ($task->tenant_id === null) {
            throw ValidationException::withMessages(['task' => 'Curriculum tasks are changed by HQ. Add your academy\'s own items to the checklist instead.']);
        }
        if ($task->created_by !== $by->id && ! $by->hasPermission('staff.manage')) {
            throw ValidationException::withMessages(['task' => 'Only whoever made this task, or an academy manager, can change it.']);
        }
    }

    /**
     * @param  list<string>  $items
     * @return list<string>
     */
    private static function cleanItems(array $items): array
    {
        $out = [];
        foreach ($items as $i) {
            $i = trim(preg_replace('/\s+/', ' ', (string) $i) ?? '');
            if ($i !== '' && ! in_array(mb_strtolower($i), array_map('mb_strtolower', $out), true)) {
                $out[] = mb_substr($i, 0, 200);
            }
        }
        if (count($out) < 2 || count($out) > 15) {
            throw ValidationException::withMessages(['items' => 'Give 2 to 15 different checklist items.']);
        }

        return $out;
    }

    /** PE-2b: the facilitator of the class (or an academy manager) adds an item to today's checklist, for this academy only. */
    public function addItem(AttendanceSession $session, string $item, User $by): PracticalChecklistItem
    {
        if ($session->practical_task_id === null) {
            throw ValidationException::withMessages(['item' => 'Choose today\'s practical task first.']);
        }
        $item = trim(preg_replace('/\s+/', ' ', $item) ?? '');
        $active = PracticalChecklistItem::query()->where('assessment_task_id', $session->practical_task_id)->whereNull('removed_at')->get();
        if ($active->contains(fn (PracticalChecklistItem $x) => mb_strtolower($x->item) === mb_strtolower($item))) {
            throw ValidationException::withMessages(['item' => 'Your academy already has this item.']);
        }
        if ($active->count() >= 10) {
            throw ValidationException::withMessages(['item' => 'Up to 10 academy items per checklist.']);
        }
        $x = PracticalChecklistItem::query()->create(['assessment_task_id' => $session->practical_task_id, 'item' => mb_substr($item, 0, 200), 'added_by' => $by->id]);
        $this->audit->record('practical.checklist_item_added', $x, null, ['task' => $session->practical_task_id, 'item' => $x->item], $by);

        return $x;
    }

    /** Removed items stay in the history; records ticked against them keep them. */
    public function removeItem(PracticalChecklistItem $x, User $by): void
    {
        if ($x->added_by !== $by->id && ! $by->hasPermission('staff.manage')) {
            throw ValidationException::withMessages(['item' => 'Only whoever added this item, or an academy manager, can remove it.']);
        }
        $x->update(['removed_at' => now(), 'removed_by' => $by->id]);
        $this->audit->record('practical.checklist_item_removed', $x, null, ['item' => $x->item], $by);
    }

    /**
     * Learners present today (checked in, late, or marked present by hand) and how.
     *
     * @return array<string, AttendanceMark>
     */
    public static function present(AttendanceSession $session): array
    {
        return AttendanceMark::query()->where('session_id', $session->id)->whereIn('status', ['present', 'late'])->get()->keyBy('enrolment_id')->all();
    }

    public function setTask(AttendanceSession $session, ?string $taskId, User $by): void
    {
        if ($taskId !== null && ! in_array($taskId, array_column(self::tasks($session), 'id'), true)) {
            throw ValidationException::withMessages(['task_id' => 'Choose a practical task of this class\'s programme.']);
        }
        $session->update(['practical_task_id' => $taskId]);
        $this->audit->record('practical.task_set', $session, null, ['task' => $taskId], $by);
    }

    /** The window for recording: from shortly before the class until 2 hours after it ends. */
    public static function open(AttendanceSession $session, ?CarbonImmutable $at = null): bool
    {
        $at ??= CarbonImmutable::now();

        return $at->gte(CarbonImmutable::parse($session->starts_at)->subMinutes(self::BEFORE_CLASS_MINUTES))
            && $at->lte(CarbonImmutable::parse($session->ends_at)->addHours(self::AFTER_CLASS_HOURS));
    }

    /**
     * A photo of the work, taken in class.
     *
     * @param  array<string, mixed>  $in  latitude, longitude, accuracy, location, taken_at (the file's time), client_id
     */
    public function photo(AttendanceSession $session, UploadedFile $file, array $in, User $by, Request $request): PracticalPhoto
    {
        if (isset($in['client_id']) && ($done = PracticalPhoto::query()->where('client_id', $in['client_id'])->first()) !== null) {
            return $done; // sent twice from an offline queue
        }
        $this->assertOpen($session);
        $mime = (string) $file->getMimeType();
        if (! in_array($mime, ['image/jpeg', 'image/webp'], true) || (int) $file->getSize() > self::PHOTO_BYTES) {
            throw ValidationException::withMessages(['photo' => 'Send a JPEG or WebP photo of 400 KB or less.']);
        }
        $raw = (string) file_get_contents((string) $file->getRealPath());
        $sha = hash('sha256', $raw);
        $flags = [];
        $taken = isset($in['taken_at']) && strtotime((string) $in['taken_at']) !== false ? CarbonImmutable::parse((string) $in['taken_at']) : null;
        // Taken before the class, or (sent live) more than 15 minutes ago. A photo sent later from the offline queue
        // is judged only against the class time.
        $queued = ! empty($in['queued']);
        $old = $taken === null || $taken->lt(CarbonImmutable::parse($session->starts_at)->subMinutes(self::BEFORE_CLASS_MINUTES))
            || (! $queued && $taken->lt(CarbonImmutable::now()->subMinutes(self::PHOTO_FRESH_MINUTES)));
        if ($old) {
            $flags[] = 'old_photo';
        }
        if (PracticalPhoto::query()->where('sha256', $sha)->exists()) {
            $flags[] = 'photo_reused';
        }
        $capture = SigningEvidence::capture($request, $in, 'signed_in', SigningEvidence::who($by));
        $flags = [...$flags, ...$this->placeFlags($session, $capture)[0]];
        $path = "practical/{$session->tenant_id}/{$session->id}/".Str::lower(Str::random(16)).($mime === 'image/webp' ? '.webp' : '.jpg');
        Storage::disk('local')->put($path, $raw);

        return PracticalPhoto::query()->create(['attendance_session_id' => $session->id, 'path' => $path, 'sha256' => $sha, 'bytes' => strlen($raw), 'taken_at' => $taken,
            'flags' => array_values(array_unique($flags)), 'taken_by' => $by->id, 'capture' => $capture, 'client_id' => $in['client_id'] ?? null]);
    }

    /**
     * Records for one or more learners at once ("Mark all done" sends them all).
     *
     * @param  array<string, mixed>  $in  enrolment_ids, status, note, checklist, photo_ids, client_id, latitude, longitude, accuracy, location
     * @return list<PracticalRecord>
     */
    public function record(AttendanceSession $session, array $in, User $by, Request $request): array
    {
        $client = isset($in['client_id']) ? (string) $in['client_id'] : null;
        if ($client !== null && PracticalRecord::query()->where('client_id', $client)->exists()) {
            return PracticalRecord::query()->where('client_id', $client)->get()->all();
        }
        $this->assertOpen($session);
        $status = (string) $in['status'];
        $ids = array_values(array_unique(array_map('strval', (array) $in['enrolment_ids'])));
        $present = self::present($session);
        $roll = Attendance::roll($session)->keyBy('id');
        foreach ($ids as $id) {
            if (! $roll->has($id)) {
                throw ValidationException::withMessages(['enrolment_ids' => 'One of these learners is not in this class.']);
            }
            if ($status !== 'note' && ! isset($present[$id])) {
                throw ValidationException::withMessages(['enrolment_ids' => 'Only learners present today can have practical work recorded. Mark them present on the register first.']);
            }
        }
        $note = trim((string) ($in['note'] ?? ''));
        if (in_array($status, ['not_yet', 'not_today', 'note', 'done_with_help'], true) && mb_strlen($note) < 3) {
            throw ValidationException::withMessages(['note' => match ($status) {
                'not_yet' => 'Say what still needs practice.',
                'not_today' => 'Say why it was not done today.',
                'done_with_help' => 'Say what help you gave.',
                default => 'Write the note.',
            }]);
        }
        // Photos by id, or by the phone's own id when they were taken with no signal and sent from the queue.
        $photos = PracticalPhoto::query()->where('attendance_session_id', $session->id)->where(fn ($q) => $q->whereIn('id', array_map('strval', (array) ($in['photo_ids'] ?? [])))
            ->orWhereIn('client_id', array_map('strval', (array) ($in['photo_client_ids'] ?? []))))->get();
        if (in_array($status, PracticalRecord::EVIDENCE, true) && $photos->isEmpty()) {
            throw ValidationException::withMessages(['photo_ids' => 'Take a photo of the work first.']);
        }
        if ($photos->count() > self::PHOTOS_PER_RECORD) {
            throw ValidationException::withMessages(['photo_ids' => 'Up to 3 photos per record.']);
        }
        $task = $session->practical_task_id;
        if ($status !== 'note' && $task === null) {
            throw ValidationException::withMessages(['task_id' => 'Choose today\'s practical task first.']);
        }
        $checklist = $this->checklist($task, $in['checklist'] ?? null);
        $capture = SigningEvidence::capture($request, $in, 'signed_in', SigningEvidence::who($by));
        [$placeFlags, $distance] = $this->placeFlags($session, $capture);

        return DB::transaction(function () use ($session, $ids, $status, $note, $checklist, $capture, $placeFlags, $distance, $photos, $present, $task, $by, $client): array {
            $out = [];
            foreach ($ids as $i => $id) {
                $flags = $placeFlags;
                if (isset($present[$id]) && $present[$id]->source !== 'learner') {
                    $flags[] = 'marked_by_hand'; // present by the facilitator's hand, not a check-in
                }
                foreach ($photos as $p) {
                    $flags = [...$flags, ...array_intersect((array) $p->flags, ['old_photo', 'photo_reused'])];
                }
                $try = 1 + PracticalRecord::query()->where('attendance_session_id', $session->id)->where('enrolment_id', $id)
                    ->where('assessment_task_id', $task)->whereIn('status', PracticalRecord::STATUSES)->where('status', '!=', 'note')->count();
                $record = PracticalRecord::query()->create([
                    'attendance_session_id' => $session->id, 'enrolment_id' => $id, 'assessment_task_id' => $status === 'note' ? null : $task,
                    'status' => $status, 'note' => $note === '' ? null : mb_substr($note, 0, 500), 'checklist' => $checklist, 'try' => $status === 'note' ? 1 : $try,
                    'flags' => array_values(array_unique($flags)), 'recorded_by' => $by->id, 'capture' => $capture, 'distance_m' => $distance,
                    'client_id' => $i === 0 ? $client : null,
                ]);
                foreach ($photos as $p) {
                    $record->photos()->attach($p->id, ['tenant_id' => $session->tenant_id]);
                }
                $out[] = $record;
            }
            $this->audit->record('practical.recorded', $session, null, ['status' => $status, 'learners' => count($ids), 'photos' => $photos->count(), 'flags' => $placeFlags], $by);
            // PE-1b: the learner's bell, once per class (later records of the same class show in their log).
            foreach ($out as $record) {
                if (PracticalRecord::query()->where('attendance_session_id', $session->id)->where('enrolment_id', $record->enrolment_id)->count() === 1) {
                    LearnerNotices::bell($record->enrolment()->with('learner.user')->firstOrFail(), 'practical_recorded', $by);
                }
            }

            return $out;
        });
    }

    /** A record made by mistake is withdrawn with a reason; it stays in the history. */
    public function withdraw(PracticalRecord $record, string $reason, User $by, Request $request): PracticalRecord
    {
        if ($record->status === 'withdrawn') {
            throw ValidationException::withMessages(['record' => 'This record is already withdrawn.']);
        }
        $record->update(['status' => 'withdrawn', 'withdrawn_reason' => mb_substr(trim($reason), 0, 300), 'withdrawn_capture' => SigningEvidence::capture($request, $request->all(), 'signed_in', SigningEvidence::who($by))]);
        $this->audit->record('practical.withdrawn', $record, null, ['reason' => trim($reason)], $by);

        return $record;
    }

    /** @return list<array{item: string, met: bool, academy?: bool}>|null */
    private function checklist(?string $taskId, mixed $rows): ?array
    {
        if ($taskId === null || ! is_array($rows) || $rows === []) {
            return null;
        }
        $items = array_values((array) (AssessmentTask::query()->find($taskId)?->settings['items'] ?? []));
        $academy = PracticalChecklistItem::query()->where('assessment_task_id', $taskId)->whereNull('removed_at')->orderBy('created_at')->pluck('item')->all();
        $rows = array_values($rows);
        $out = [];
        foreach ($items as $i => $item) {
            $out[] = ['item' => (string) $item, 'met' => (bool) ($rows[$i] ?? false)];
        }
        foreach ($academy as $j => $item) { // PE-2b: the academy's own items, ticked after the curriculum's
            $out[] = ['item' => (string) $item, 'met' => (bool) ($rows[count($items) + $j] ?? false), 'academy' => true];
        }

        return $out;
    }

    /**
     * Where the phone was compared with the centre: no location, or outside the centre's fence, is flagged.
     *
     * @param  array<string, mixed>  $capture
     * @return array{0: list<string>, 1: int|null}
     */
    private function placeFlags(AttendanceSession $session, array $capture): array
    {
        if ($session->place !== 'centre') {
            return [[], null];
        }
        if (! isset($capture['lat'], $capture['lng'])) {
            return [['no_location'], null];
        }
        $centre = $session->centre;
        if ($centre === null || $centre->latitude === null || $centre->longitude === null) {
            return [[], null];
        }
        $distance = Attendance::metres((float) $capture['lat'], (float) $capture['lng'], (float) $centre->latitude, (float) $centre->longitude);

        return [$distance - (int) ($capture['accuracy_m'] ?? 0) > max(50, (int) $centre->geofence_radius_m) ? ['outside_centre'] : [], $distance];
    }

    private function assertOpen(AttendanceSession $session): void
    {
        if (! self::open($session)) {
            throw ValidationException::withMessages(['session' => 'Practical work can be recorded during the class and up to 2 hours after it.']);
        }
    }
}
