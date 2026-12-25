<?php

declare(strict_types=1);

namespace App\Attendance;

use App\Audit\AuditLogger;
use App\Documents\SigningEvidence;
use App\Learning\LearnerNotices;
use App\Models\AssessmentDecision;
use App\Models\AttendanceSession;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\PracticalRecord;
use App\Models\PracticalReply;
use App\Models\PracticeSend;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * PE-1b (approved by Srini, 25 Dec 2026): the learner sees the practical work recorded for them in class, with the
 * facilitator's notes and photos, and answers it (with a photo if they like) or says "That's not right"; staff answer
 * in the same thread. Every reply keeps where, when, IP and device.
 */
final class PracticalReplies
{
    public const PHOTO_BYTES = 400 * 1024;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * The learner's enrolments (they may be in more than one class).
     *
     * @return list<string>
     */
    public static function enrolmentsOf(User $user): array
    {
        $learners = Learner::query()->where('user_id', $user->id)->pluck('id');

        return Enrolment::query()->whereIn('learner_id', $learners)->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
    }

    /**
     * The learner's practical log, newest class first (withdrawn records are left out).
     *
     * @return list<array<string, mixed>>
     */
    public static function log(User $user): array
    {
        $records = PracticalRecord::query()->with(['photos:id', 'recorder:id,name', 'task:id,code,title', 'replies.writer:id,name'])
            ->whereIn('enrolment_id', self::enrolmentsOf($user))->where('status', '!=', 'withdrawn')->latest()->orderByDesc('try')->limit(200)->get();
        $sessions = AttendanceSession::query()->with('cohort:id,name')->whereIn('id', $records->pluck('attendance_session_id')->unique())->get()->keyBy('id');
        $decided = AssessmentDecision::query()->with('assessor:id,name')->whereIn('practical_record_id', $records->pluck('id'))->get()->keyBy('practical_record_id');

        return $records->map(function (PracticalRecord $r) use ($sessions, $decided): array {
            $d = $decided[$r->id] ?? null;
            $s = $sessions[$r->attendance_session_id] ?? null;

            return [
                'id' => $r->id, 'status' => $r->status, 'note' => $r->note, 'try' => $r->try, 'by' => $r->recorder?->name, 'at' => $r->created_at->toIso8601String(),
                'task' => $r->task === null ? null : ['code' => $r->task->code, 'title' => $r->task->title],
                'class' => $s?->cohort->name, 'session_title' => $s?->title, 'session_at' => $s?->starts_at->toIso8601String(),
                'photo_ids' => $r->photos->pluck('id')->all(), 'not_right' => in_array('not_right', (array) $r->flags, true),
                'replies' => $r->replies->map(fn (PracticalReply $x) => self::out($x))->all(),
                // PE-1b: the assessor's sign-off resting on this record.
                'decision' => $d === null ? null : ['result' => $d->result, 'feedback' => $d->feedback, 'by' => $d->assessor->name, 'at' => $d->created_at->toIso8601String()],
            ];
        })->values()->all();
    }

    /**
     * PE-1b: simulators the facilitator sent after class, newest first, with where to open them.
     *
     * @return list<array<string, mixed>>
     */
    public static function practice(User $user): array
    {
        return PracticeSend::query()->with(['activity:id,code,title', 'sender:id,name'])->whereIn('enrolment_id', self::enrolmentsOf($user))->latest()->limit(30)->get()
            ->map(fn (PracticeSend $p) => ['id' => $p->id, 'enrolment_id' => $p->enrolment_id, 'activity_id' => $p->activity_id, 'title' => $p->activity->title,
                'by' => $p->sender?->name, 'at' => $p->created_at->toIso8601String()])->values()->all();
    }

    /** @return array<string, mixed> */
    public static function out(PracticalReply $x): array
    {
        return ['id' => $x->id, 'author' => $x->author, 'name' => $x->writer?->name, 'body' => $x->body, 'not_right' => $x->not_right,
            'photo' => $x->photo_path !== null, 'at' => $x->created_at->toIso8601String()];
    }

    /** May this learner see this record? */
    public static function learnerOwns(User $user, PracticalRecord $record): bool
    {
        return in_array($record->enrolment_id, self::enrolmentsOf($user), true);
    }

    /**
     * Add a reply. The learner may flag "That's not right" (the record is then flagged for the assessor); staff
     * replies send the learner a bell message.
     *
     * @param  array<string, mixed>  $in
     */
    public function reply(PracticalRecord $record, string $author, User $by, array $in, ?UploadedFile $photo, Request $request): PracticalReply
    {
        if (isset($in['client_id']) && ($done = PracticalReply::query()->where('client_id', $in['client_id'])->first()) !== null) {
            return $done; // sent twice
        }
        if ($record->status === 'withdrawn') {
            throw ValidationException::withMessages(['record' => 'This record was withdrawn by the academy.']);
        }
        $notRight = $author === 'learner' && ! empty($in['not_right']);
        $body = trim((string) ($in['body'] ?? ''));
        if (mb_strlen($body) < ($notRight ? 3 : 1)) {
            throw ValidationException::withMessages(['body' => $notRight ? 'Say what is not right.' : 'Write your reply.']);
        }
        [$path, $sha] = [null, null];
        if ($photo !== null) {
            $mime = (string) $photo->getMimeType();
            if (! in_array($mime, ['image/jpeg', 'image/webp'], true) || (int) $photo->getSize() > self::PHOTO_BYTES) {
                throw ValidationException::withMessages(['photo' => 'Send a JPEG or WebP photo of 400 KB or less.']);
            }
            $raw = (string) file_get_contents((string) $photo->getRealPath());
            $sha = hash('sha256', $raw);
            $path = "practical/{$record->tenant_id}/{$record->attendance_session_id}/replies/".Str::lower(Str::random(16)).($mime === 'image/webp' ? '.webp' : '.jpg');
            Storage::disk('local')->put($path, $raw);
        }
        $capture = SigningEvidence::capture($request, $in, 'signed_in', SigningEvidence::who($by));

        $reply = DB::transaction(function () use ($record, $author, $by, $body, $notRight, $path, $sha, $capture, $in): PracticalReply {
            $reply = PracticalReply::query()->create(['practical_record_id' => $record->id, 'author_id' => $by->id, 'author' => $author, 'body' => mb_substr($body, 0, 1000),
                'not_right' => $notRight, 'photo_path' => $path, 'photo_sha256' => $sha, 'capture' => $capture, 'client_id' => $in['client_id'] ?? null]);
            if ($notRight && ! in_array('not_right', (array) $record->flags, true)) {
                $record->forceFill(['flags' => [...(array) $record->flags, 'not_right']])->save();
            }

            return $reply;
        });
        $this->audit->record($notRight ? 'practical.disputed' : 'practical.replied', $record, null, ['author' => $author, 'photo' => $path !== null], $by);
        if ($author === 'staff') {
            LearnerNotices::bell($record->enrolment()->with('learner.user')->firstOrFail(), 'practical_reply', $by);
        }

        return $reply;
    }
}
