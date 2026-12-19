<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Ai\AnswerCutOff;
use App\Ai\Claude;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** 19 Dec 2026: an answer cut off at the length cap is asked for once more with twice the room. */
final class ClaudeRetryTest extends TestCase
{
    use RefreshDatabase; // the AI usage it records must not reach other tests

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.key' => 'test-key', 'services.anthropic.model' => 'claude-test', 'services.anthropic.url' => 'https://api.anthropic.com']);
    }

    /** @param array<string, mixed> $json */
    private static function answer(array $json, string $stop = 'end_turn'): array
    {
        return ['content' => [['type' => 'text', 'text' => json_encode($json)]], 'stop_reason' => $stop, 'usage' => ['input_tokens' => 10, 'output_tokens' => 10]];
    }

    public function test_a_cut_off_answer_is_retried_with_twice_the_room(): void
    {
        Http::fakeSequence('api.anthropic.com/*')->push(self::answer(['part' => 1], 'max_tokens'))->push(self::answer(['ok' => true]));

        $this->assertSame(['ok' => true], app(Claude::class)->json('sys', 'prompt', 6000));
        $sent = [];
        Http::assertSent(function (HttpRequest $r) use (&$sent): bool {
            $sent[] = $r['max_tokens'];

            return true;
        });
        $this->assertSame([6000, 12000], $sent);
    }

    public function test_it_gives_up_when_still_cut_off_at_the_cap(): void
    {
        Http::fakeSequence('api.anthropic.com/*')->push(self::answer([], 'max_tokens'))->push(self::answer([], 'max_tokens'));

        $this->expectException(AnswerCutOff::class);
        $this->expectExceptionMessage('even with extra room');
        app(Claude::class)->json('sys', 'prompt', 9000);
    }
}
