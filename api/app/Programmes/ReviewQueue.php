<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Models\Activity;
use App\Models\AssessmentTask;
use App\Models\ContentComment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The SME review queue (Sprint 6.4c): every lesson, scenario and assessment task, across programmes, that is
 * waiting for an expert's English sign-off, with its open comments. AI drafts come first, oldest first, because
 * they need expert eyes most (decision 1). Sign-off itself stays in each studio, next to the content.
 */
final class ReviewQueue
{
    /** @return list<array<string, mixed>> */
    public function items(): array
    {
        $open = ContentComment::query()->whereNull('resolved_at')->selectRaw('subject_id, count(*) as n')->groupBy('subject_id')->pluck('n', 'subject_id');
        $programmes = DB::table('programme_versions')->join('programmes', 'programmes.id', '=', 'programme_versions.programme_id')
            ->pluck('programmes.code', 'programme_versions.id');
        $titles = DB::table('programmes')->pluck('title', 'code');
        $row = function (string $type, string $kind, string $id, string $code, string $title, string $versionId, array $draft, mixed $updated) use ($open, $programmes, $titles): ?array {
            $review = (array) ($draft['review'] ?? []);
            if (isset($review['en']['by'])) {
                return null;
            }
            $programme = (string) ($programmes[$versionId] ?? '');

            return [
                'type' => $type, 'kind' => $kind, 'id' => $id, 'code' => $code, 'title' => $title,
                'programme' => ['code' => $programme, 'title' => $titles[$programme] ?? $programme],
                'ai' => (bool) ($review['en']['ai'] ?? false), 'open_comments' => (int) ($open[$id] ?? 0),
                'updated_at' => $updated instanceof \DateTimeInterface ? $updated->format(DATE_ATOM) : null,
            ];
        };

        $items = [];
        foreach (Activity::query()->whereNotNull('draft')->get() as $a) {
            $r = $row('activity', $a->kind, $a->id, $a->code, $a->title, $a->programme_version_id, (array) $a->draft, $a->draft_updated_at ?? $a->updated_at);
            $r !== null && $items[] = $r;
        }
        foreach (AssessmentTask::query()->whereNotNull('draft')->get() as $t) {
            $r = $row('task', $t->kind, $t->id, $t->code, $t->title, $t->programme_version_id, (array) $t->draft, $t->draft_updated_at ?? $t->updated_at);
            $r !== null && $items[] = $r;
        }
        usort($items, fn ($x, $y) => [$y['ai'], $x['updated_at']] <=> [$x['ai'], $y['updated_at']]);

        return $items;
    }

    /** @return list<array<string, mixed>> */
    public function comments(string $type, string $id): array
    {
        return ContentComment::query()->where('subject_type', $type)->where('subject_id', $id)->orderBy('created_at')->get()
            ->map(fn (ContentComment $c) => self::present($c))->values()->all();
    }

    public function add(string $type, string $id, ?string $ref, string $body, User $author): ContentComment
    {
        $exists = $type === 'activity' ? Activity::query()->whereKey($id)->exists() : AssessmentTask::query()->whereKey($id)->exists();
        if (! $exists) {
            throw ValidationException::withMessages(['subject_id' => 'That item does not exist.']);
        }

        return ContentComment::query()->create(['subject_type' => $type, 'subject_id' => $id, 'ref' => $ref, 'body' => $body, 'author_id' => $author->id, 'author_name' => $author->name]);
    }

    public function resolve(ContentComment $c, bool $resolved, User $actor): ContentComment
    {
        $c->update($resolved ? ['resolved_at' => now(), 'resolved_by' => $actor->name] : ['resolved_at' => null, 'resolved_by' => null]);

        return $c;
    }

    /** @return array<string, mixed> */
    public static function present(ContentComment $c): array
    {
        return ['id' => $c->id, 'ref' => $c->ref, 'body' => $c->body, 'author' => $c->author_name, 'at' => $c->created_at->toIso8601String(),
            'resolved' => $c->resolved_at !== null, 'resolved_by' => $c->resolved_by, 'shot' => $c->shot !== null]; // V1: a picture of the reviewer's view
    }
}
