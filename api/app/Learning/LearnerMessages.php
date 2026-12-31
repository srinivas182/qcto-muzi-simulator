<?php

declare(strict_types=1);

namespace App\Learning;

use App\Audit\AuditLogger;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\LearnerMessage;
use App\Models\User;

/**
 * U5-1b (preview L1): facilitator messages to a learner. The facilitator writes one short message from the class or
 * from "Needs you today"; the learner sees it under the bell and in Coming up. Each send is audited (POPIA).
 */
final class LearnerMessages
{
    public const LIST = 20;

    public function __construct(private readonly AuditLogger $audit) {}

    public function send(Enrolment $e, User $from, string $body): LearnerMessage
    {
        $m = LearnerMessage::query()->create(['enrolment_id' => $e->id, 'from_user_id' => $from->id, 'body' => trim($body)]);
        $this->audit->record('learning.message_sent', $e, null, ['message' => $m->id], $from);

        return $m;
    }

    /**
     * The learner's latest messages, newest first, and how many are unread.
     *
     * @return array{unread: int, items: list<array{id: string, enrolment_id: string, programme: string, from: string|null, body: string, at: string, read: bool, kind: string|null}>}
     */
    public function forLearner(Learner $learner): array
    {
        $ids = Enrolment::query()->where('learner_id', $learner->id)->pluck('id');
        $q = LearnerMessage::query()->whereIn('enrolment_id', $ids);
        $unread = (clone $q)->whereNull('read_at')->count();
        $items = $q->with(['from', 'enrolment.programme'])->latest()->limit(self::LIST)->get()
            ->map(fn (LearnerMessage $m) => [
                'id' => $m->id, 'enrolment_id' => $m->enrolment_id, 'programme' => $m->enrolment->programme->title,
                'from' => $m->from?->name, 'body' => $m->body, 'at' => $m->created_at->toIso8601String(), 'read' => $m->read_at !== null, 'kind' => $m->kind,
            ])->values()->all();

        return ['unread' => $unread, 'items' => $items];
    }

    public function markRead(Learner $learner): int
    {
        $ids = Enrolment::query()->where('learner_id', $learner->id)->pluck('id');

        return LearnerMessage::query()->whereIn('enrolment_id', $ids)->whereNull('read_at')->update(['read_at' => now()]);
    }
}
