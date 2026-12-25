<?php

declare(strict_types=1);

namespace App\Assistant;

use App\Ai\Claude;
use App\Audit\AuditLogger;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * J3a "Ask": one assistant for every role. It answers from the person's own permitted facts (AssistantContext),
 * links only to screens they can open, never acts by itself, and keeps no history on the server.
 */
final class Assistant
{
    public const DAILY_LEARNER = 30;

    public const DAILY_STAFF = 60;

    private const LANGS = ['en' => 'English', 'af' => 'Afrikaans', 'zu' => 'isiZulu', 'xh' => 'isiXhosa'];

    public function __construct(private readonly Claude $ai, private readonly AuditLogger $audit) {}

    /** A provider can switch Ask off for its people (HQ always has it). */
    public static function enabledFor(?Tenant $tenant): bool
    {
        return $tenant === null || ! (bool) ($tenant->settings['assistant']['off'] ?? false);
    }

    public function available(): bool
    {
        return $this->ai->configured();
    }

    /** @param list<string> $permissions */
    public static function daily(array $permissions): int
    {
        return array_diff($permissions, ['learning.use', 'review_pack.view']) === [] ? self::DAILY_LEARNER : self::DAILY_STAFF;
    }

    /** @param list<string> $permissions */
    public function left(User $user, array $permissions): int
    {
        return max(0, self::daily($permissions) - (int) Cache::get($this->counter($user), 0));
    }

    /**
     * @param  list<string>  $permissions
     * @param  list<array{q: string, a: string}>  $history  the last turns from the open panel (not stored)
     * @return array{answer: string, links: list<array{path: string, label: string}>, actions: list<array{type: string, enrolment_id: string, learner: string}>, left: int}|null null at the daily limit
     */
    public function ask(User $user, string $area, array $permissions, string $question, string $page, string $locale, array $history = []): ?array
    {
        if (! $this->ai->configured()) {
            throw new RuntimeException('AI is not configured.');
        }
        $key = $this->counter($user);
        $used = (int) Cache::get($key, 0);
        $daily = self::daily($permissions);
        if ($used >= $daily) {
            return null;
        }

        $context = new AssistantContext;
        $built = $context->build($user, $area, $permissions, $question);
        $names = $context->names;
        $language = self::LANGS[$locale] ?? 'English';
        $turns = array_map(fn (array $t) => ['you_were_asked' => $names->hide($t['q']), 'you_answered' => $names->hide($t['a'])], array_slice($history, -6));

        $system = 'You are "Ask", the assistant inside SimuWork, a training platform for South African QCTO occupational programmes '
            ."(3D workplace simulators, video lessons, practice tests). You are talking to a {$built['role']}. "
            .'Answer only from the FACTS and HELP given, and say plainly when the facts do not cover the question; never invent numbers, names, dates or screens. '
            .'Be brief, friendly and practical: at most 6 short sentences or a short list. '
            ."Write in {$language}, in plain words for someone who may be new to computers. "
            .'Learners appear as "Learner 1", "Learner 2"…: use those labels exactly. '
            .'You never take actions yourself: suggest the next step and point to the right screen; where FACTS list actions_you_may_suggest, you may add an action card that the person confirms. Never help with answers to a real assessment or test. Amounts are in South African rand. '
            .'For "links", choose up to 3 paths ONLY from the allowed list, most useful first.';
        $prompt = json_encode([
            'page_the_person_is_on' => $page,
            'today' => now()->toDateString(),
            'facts' => $built['facts'],
            'allowed_links' => array_keys($context->links),
            'earlier_in_this_chat' => $turns,
            'question' => $names->hide($question),
            'answer_format' => ['answer' => 'text', 'links' => [['path' => 'one of allowed_links', 'label' => 'short button text']],
                'actions' => [['type' => 'remind', 'learner' => 'Learner N (only when actions_you_may_suggest allows it and it helps)']]],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

        $data = $this->ai->json($system, $prompt, 1200);
        Cache::put($key, $used + 1, now()->endOfDay());

        $links = [];
        foreach ((array) ($data['links'] ?? []) as $l) {
            $path = is_array($l) ? (string) ($l['path'] ?? '') : '';
            if (isset($context->links[$path]) && count($links) < 3) {
                $links[] = ['path' => $path, 'label' => mb_substr(trim((string) ($l['label'] ?? '')) ?: $context->links[$path], 0, 60)];
            }
        }
        // J3b: action cards. Only the reminder, only for staff who may send it, only for learners in their facts.
        $actions = [];
        if (in_array('learners.manage', $permissions, true)) {
            foreach ((array) ($data['actions'] ?? []) as $a) {
                $alias = is_array($a) ? (string) ($a['learner'] ?? '') : '';
                $eid = $context->enrolments[$alias] ?? null;
                if (is_array($a) && ($a['type'] ?? '') === 'remind' && $eid !== null && ! in_array($eid, array_column($actions, 'enrolment_id'), true) && count($actions) < 5) {
                    $actions[] = ['type' => 'remind', 'enrolment_id' => $eid, 'learner' => $names->restore($alias)];
                }
            }
        }
        if ($built['role'] !== 'learner') {
            // Staff questions are audited (who, where, which facts were used), never the question or the answer.
            $this->audit->record('assistant.asked', null, null, ['page' => mb_substr($page, 0, 120), 'facts' => $context->tools], $user);
        }

        return [
            'answer' => $names->restore(trim((string) ($data['answer'] ?? ''))),
            'links' => $links,
            'actions' => $actions,
            'left' => max(0, $daily - $used - 1),
        ];
    }

    private function counter(User $user): string
    {
        return 'ask:'.$user->id.':'.now()->toDateString();
    }
}
