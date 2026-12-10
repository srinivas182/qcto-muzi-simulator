<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Access\AccessTestCase;

/** W11: HQ describes a use case and gets a draft simulator, then improves it with feedback instead of starting again. */
final class SimulatorFromDescriptionTest extends AccessTestCase
{
    private string $author;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.key' => 'test-key', 'services.anthropic.model' => 'claude-test']);
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->author] = $this->person(null, 'scenario_designer');
    }

    /** @param array<string, mixed> $body */
    private function hq(string $method, string $path, array $body = [], ?string $token = null): TestResponse
    {
        return $this->fresh()->json($method, $this->url('/platform'.$path, self::HQ), $body, $this->bearer($token ?? $this->author));
    }

    /** @param array<string, mixed> $json */
    private function ai(array ...$json): void
    {
        $seq = Http::sequence();
        foreach ($json as $j) {
            $seq->push(['content' => [['type' => 'text', 'text' => json_encode($j)]]]);
        }
        Http::fake(['api.anthropic.com/*' => $seq]);
    }

    private const DRAFT = [
        'title' => 'RAM upgrade for a slow office PC', 'summary' => 'Mrs Dlamini’s PC is slow; fit more RAM safely.', 'minutes' => 9,
        'scene' => 'pc-bench', 'family' => 'Hardware upgrades', 'difficulty' => 'medium', 'outcomes' => ['TS-2.2', 'NOPE-1'],
        'job' => ['minutes' => 9, 'customer' => 'Mrs Dlamini runs a small accounting office in Soweto.'],
        'steps' => [
            ['id' => 'power', 'type' => 'tap', 'target' => 'wall-switch', 'prompt' => 'Make the PC safe first.', 'why' => 'A live PC can shock you.', 'critical' => true, 'outcome' => 'TS-2.2'],
            ['id' => 'strap', 'type' => 'tap', 'target' => 'strap', 'prompt' => 'Protect the parts from static.', 'why' => 'Static kills RAM.'],
            ['id' => 'fitram', 'type' => 'place', 'target' => 'ram-new', 'slot' => 'slot-a1', 'prompt' => 'Fit the new RAM.', 'why' => 'More memory, faster PC.'],
            ['id' => 'ghost', 'type' => 'tap', 'target' => 'not-in-scene', 'prompt' => 'Bad object.'],
        ],
    ];

    public function test_hq_describes_a_use_case_and_gets_a_draft_simulator_it_can_improve_with_feedback(): void
    {
        $better = self::DRAFT;
        $better['steps'][1]['prompt'] = 'Put on the anti-static strap.';
        $this->ai(self::DRAFT, $better);
        $res = $this->hq('POST', '/programmes/technical-support/simulators/describe', ['description' => 'A client says her office PC is very slow. The learner must upgrade the RAM safely.'])
            ->assertCreated()->json('data');
        $this->assertSame(['scenario', 'draft', 'RAM upgrade for a slow office PC', 'Hardware upgrades', 'medium', 'pc-bench'],
            [$res['kind'], $res['status'], $res['title'], $res['family'], $res['difficulty'], $res['draft']['scenario']['scene']]);
        $this->assertSame(['TS-2.2'], $res['outcomes']); // outcomes not in the programme are dropped
        $this->assertSame(['en' => 'ai'], $res['review']); // marked as an AI draft; never as expert-reviewed
        $this->assertStringContainsString('upgrade the RAM', (string) $res['prompt']);
        $this->assertNotEmpty($res['draft']['scenario']['steps']);
        Http::assertSent(fn (HttpRequest $r) => str_contains((string) json_encode($r->data()), 'pc-bench') && str_contains((string) json_encode($r->data()), 'Technical Support'));

        // Feedback improves the same simulator (same id and code) instead of making a new one.
        $after = $this->hq('POST', "/activities/{$res['id']}/ai-improve", ['feedback' => 'Say "anti-static strap" in step 2 so learners know the tool.'])->assertOk()->json('data');
        $this->assertSame([$res['id'], $res['code']], [$after['id'], $after['code']]);
        $this->assertSame('Put on the anti-static strap.', $after['draft']['scenario']['steps'][1]['prompt']);
        $this->assertSame('Say "anti-static strap" in step 2 so learners know the tool.', $after['feedback'][0]['text']);
        $this->assertSame($res['prompt'], $after['prompt']); // the original description is kept
        Http::assertSent(fn (HttpRequest $r) => str_contains((string) json_encode($r->data()), 'anti-static strap') && str_contains((string) json_encode($r->data()), 'Protect the parts from static.'));

        // A normal edit in the studio keeps the description and feedback history.
        $this->hq('PATCH', "/activities/{$res['id']}", ['title' => 'RAM upgrade, Soweto office'])->assertOk();
        $this->assertCount(1, $this->hq('GET', "/activities/{$res['id']}")->json('data.feedback'));
    }

    public function test_a_quiz_like_draft_is_sent_back_once_to_become_hands_on(): void
    {
        $quiz = self::DRAFT;
        $quiz['steps'] = array_map(fn (int $i) => ['id' => "ask{$i}x", 'type' => 'choose', 'prompt' => "Question {$i}?", 'options' => ['Right', 'Wrong'], 'answer' => 0, 'why' => 'Because.'], range(1, 5));
        $quiz['steps'][] = self::DRAFT['steps'][0];
        $this->ai($quiz, self::DRAFT);
        $res = $this->hq('POST', '/programmes/technical-support/simulators/describe', ['description' => 'A client says her office PC is very slow. The learner must upgrade the RAM safely.'])
            ->assertCreated()->json('data');
        $types = array_column($res['draft']['scenario']['steps'], 'type');
        $this->assertSame(['tap', 'tap', 'place'], $types); // the corrected, hands-on version (and no step on an object the scene lacks)
        Http::assertSentCount(2);
        Http::assertSent(fn (HttpRequest $r) => str_contains((string) json_encode($r->data()), 'too many question steps'));
    }

    public function test_it_explains_plainly_when_ai_is_off_or_the_scene_is_wrong(): void
    {
        config(['services.anthropic.key' => '']);
        $this->hq('POST', '/programmes/technical-support/simulators/describe', ['description' => 'A client says her office PC is very slow and needs RAM.'])
            ->assertUnprocessable()->assertJsonValidationErrors('ai');
        config(['services.anthropic.key' => 'test-key']);
        $this->hq('POST', '/programmes/technical-support/simulators/describe', ['description' => 'short'])->assertUnprocessable()->assertJsonValidationErrors('description');
        $this->ai(['scene' => 'moon-base'] + self::DRAFT);
        $this->hq('POST', '/programmes/technical-support/simulators/describe', ['description' => 'A client says her office PC is very slow and needs RAM.'])
            ->assertUnprocessable()->assertJsonValidationErrors('ai');
        [, $learnerless] = $this->person(null, 'sme_reviewer');
        $this->hq('POST', '/programmes/technical-support/simulators/describe', ['description' => 'A client says her office PC is very slow and needs RAM.'], $learnerless)->assertForbidden();
    }
}
