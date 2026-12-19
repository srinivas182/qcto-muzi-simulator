<?php

declare(strict_types=1);

namespace App\Ai;

use App\Platform\PlatformSettings;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * A small client for Anthropic's Messages API, used by Course Studio to draft lessons and translations.
 * Only programme content (outcomes, lesson text) is ever sent: never learner or provider data.
 */
final class Claude
{
    /** Platform settings holding the AI key and model (encrypted). */
    public const SETTING_KEY = 'ai.anthropic_key';

    public const SETTING_MODEL = 'ai.anthropic_model';

    public function __construct(private readonly PlatformSettings $settings) {}

    /** The key HQ saved in Settings (Sprint 6.5a), else the server's ANTHROPIC_API_KEY. */
    public function key(): string
    {
        return $this->settings->get(self::SETTING_KEY) ?? (string) config('services.anthropic.key');
    }

    public function model(): string
    {
        return $this->settings->get(self::SETTING_MODEL) ?? (string) config('services.anthropic.model');
    }

    /** Where the key comes from: HQ Settings, the server environment, or nowhere. */
    public function source(): ?string
    {
        return $this->settings->get(self::SETTING_KEY) !== null ? 'settings' : ((string) config('services.anthropic.key') !== '' ? 'env' : null);
    }

    public function configured(): bool
    {
        return $this->key() !== '';
    }

    /**
     * Ask for a JSON answer and decode it.
     *
     * @param  list<array{media_type: string, data: string}>  $documents  B1: files sent with the prompt (a curriculum PDF), base64
     * @return array<string, mixed>
     */
    public function json(string $system, string $prompt, int $maxTokens = 4000, array $documents = []): array
    {
        try {
            return $this->ask($system, $prompt, $maxTokens, $documents);
        } catch (AnswerCutOff $e) {
            // 19 Dec 2026: a long answer (a simulator job, a test's questions) hit the length cap. Ask once more with
            // twice the room instead of failing the item, so a programme builds in one run.
            if ($maxTokens >= self::MAX_TOKENS) {
                throw $e;
            }

            return $this->ask($system, $prompt, min(self::MAX_TOKENS, $maxTokens * 2), $documents);
        }
    }

    /** The most a single answer may use when a cut-off answer is retried. */
    public const MAX_TOKENS = 16000;

    /**
     * @param  list<array{media_type: string, data: string}>  $documents
     * @return array<string, mixed>
     */
    private function ask(string $system, string $prompt, int $maxTokens, array $documents): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('AI drafting is not set up: add ANTHROPIC_API_KEY.');
        }
        $res = Http::withHeaders([
            'x-api-key' => $this->key(),
            'anthropic-version' => '2023-06-01',
        ])->timeout(max(120, intdiv($maxTokens, 40)))->retry(2, 2000, throw: false)->post(rtrim((string) config('services.anthropic.url'), '/').'/v1/messages', [
            'model' => $this->model(),
            'max_tokens' => $maxTokens,
            'system' => $system."\nAnswer with one JSON object only, no other text.",
            'messages' => [['role' => 'user', 'content' => $documents === [] ? $prompt : [
                ...array_map(fn (array $d) => ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => $d['media_type'], 'data' => $d['data']]], $documents),
                ['type' => 'text', 'text' => $prompt],
            ]]],
        ]);
        if (! $res->successful()) {
            throw new RuntimeException('The AI service did not answer (HTTP '.$res->status().'). Try again.');
        }
        AiUsage::record($this->model(), (int) $res->json('usage.input_tokens', 0), (int) $res->json('usage.output_tokens', 0)); // U4-1: tokens only
        if ($res->json('stop_reason') === 'max_tokens') {
            throw new AnswerCutOff('The AI draft was too long and was cut off, even with extra room. Try a smaller batch (for example fewer questions).');
        }
        $text = collect((array) $res->json('content'))->where('type', 'text')->pluck('text')->implode('');
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        $data = $start !== false && $end !== false ? json_decode(substr($text, $start, $end - $start + 1), true) : null;
        if (! is_array($data)) {
            throw new RuntimeException('The AI answer could not be read. Try again.');
        }

        return $data;
    }
}
