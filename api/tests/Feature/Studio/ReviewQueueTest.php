<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Learning\ActivityCatalogue;
use App\Models\ProgrammeVersion;
use App\Programmes\GuideImporter;
use App\Tenancy\TenantContext;
use Illuminate\Support\Str;
use Tests\Feature\Access\AccessTestCase;

/** Sprint 6.4c: the SME review queue and comments on HQ content. */
final class ReviewQueueTest extends AccessTestCase
{
    public function test_smes_see_what_waits_for_sign_off_ai_drafts_first_and_can_comment_and_resolve(): void
    {
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $sme] = $this->person(null, 'sme_reviewer');
        [, $author] = $this->person(null, 'scenario_designer');
        $version = ProgrammeVersion::query()->whereHas('programme', fn ($q) => $q->where('code', 'technical-support'))->where('status', 'published')->firstOrFail();
        $ids = app(TenantContext::class)->runAs(null, function () use ($version): array {
            $c = app(ActivityCatalogue::class);
            $mine = $c->create($version, ['kind' => 'lesson', 'code' => 'TS-L01', 'title' => 'Hand-written lesson', 'weight' => 1], ['TS-1.1']);
            $mine->update(['draft' => ['blocks' => [], 'review' => []], 'draft_updated_at' => now()->subDays(3)]);
            $ai = $c->create($version, ['kind' => 'scenario', 'code' => 'TS-S01', 'title' => 'AI scenario', 'weight' => 1], ['TS-1.1']);
            $ai->update(['draft' => ['scene' => 'phone-call', 'steps' => [], 'review' => ['en' => ['ai' => true]]], 'draft_updated_at' => now()]);
            $done = $c->create($version, ['kind' => 'lesson', 'code' => 'TS-L02', 'title' => 'Signed off', 'weight' => 1], ['TS-1.1']);
            $done->update(['draft' => ['blocks' => [], 'review' => ['en' => ['by' => 'Zanele (SME)']]]]);

            return ['mine' => $mine->id, 'ai' => $ai->id];
        }, platform: true);
        $hq = fn (string $method, string $path, array $body = [], ?string $token = null) => $this->fresh()->json($method, $this->url('/platform'.$path, self::HQ), $body, $this->bearer($token ?? $sme));

        $queue = $hq('GET', '/review-queue')->assertOk()->json('data');
        $this->assertSame(['TS-S01', 'TS-L01'], array_column($queue, 'code')); // the AI draft first; the signed-off lesson is not waiting
        $this->assertSame(['technical-support', true, 0], [$queue[0]['programme']['code'], $queue[0]['ai'], $queue[0]['open_comments']]);

        $c = $hq('POST', '/content-comments', ['subject_type' => 'activity', 'subject_id' => $ids['ai'], 'ref' => 'verify', 'body' => 'Mark this step critical: it is a POPIA risk.'])
            ->assertCreated()->assertJsonPath('data.author', fn ($n) => is_string($n) && $n !== '')->json('data');
        $hq('POST', '/content-comments', ['subject_type' => 'activity', 'subject_id' => $ids['ai'], 'body' => 'Done, please check.'], $author)->assertCreated(); // authors answer in the same thread
        $hq('POST', '/content-comments', ['subject_type' => 'activity', 'subject_id' => (string) Str::uuid(), 'body' => 'Lost'])->assertUnprocessable();
        $hq('POST', '/content-comments', ['subject_type' => 'provider', 'subject_id' => $ids['ai'], 'body' => 'No'])->assertUnprocessable();
        $this->assertSame(2, $hq('GET', '/review-queue')->json('data.0.open_comments'));

        $thread = $hq('GET', "/content-comments/activity/{$ids['ai']}")->assertOk()->json('data');
        $this->assertSame(['verify', null], array_column($thread, 'ref'));
        $hq('PATCH', "/content-comments/{$c['id']}", ['resolved' => true])->assertOk()->assertJsonPath('data.resolved', true);
        $this->assertSame(1, $hq('GET', '/review-queue')->json('data.0.open_comments'));

        // Providers can't reach HQ's review queue.
        [, $admin] = $this->person($this->ubuntu, 'tp_admin');
        $hq('GET', '/review-queue', [], $admin)->assertUnauthorized();
    }
}
