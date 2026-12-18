<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Jobs\MakeClassroomVideo;
use App\Jobs\WriteClassroomScript;
use App\Learning\LessonContent;
use App\Learning\LessonStudio;
use App\Models\Activity;
use App\Models\ProgrammeSource;
use App\Models\ProgrammeVersion;
use App\Programmes\GuideImporter;
use App\Programmes\ProgrammeVersions;
use App\Tenancy\TenantContext;
use App\Video\SlideClips;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Access\AccessTestCase;

/** Sprint 4.2: Course Studio — lesson drafts, AI drafting and translation, review, publishing, assets. */
final class LessonStudioTest extends AccessTestCase
{
    private string $author;

    private string $reviewer;

    private string $publisher;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.key' => 'test-key', 'services.anthropic.model' => 'claude-test']);
        app(GuideImporter::class)->import(publish: true);
        app(TenantContext::class)->clear();
        [, $this->author] = $this->person(null, 'scenario_designer');
        [, $this->reviewer] = $this->person(null, 'sme_reviewer');
        [, $this->publisher] = $this->person(null, 'content_manager');
    }

    /** @param array<string, mixed> $body */
    private function hq(string $method, string $path, array $body = [], ?string $token = null): TestResponse
    {
        return $this->fresh()->json($method, $this->url('/platform'.$path, self::HQ), $body, $this->bearer($token ?? $this->author));
    }

    private function lesson(): string
    {
        return (string) $this->hq('POST', '/programmes/technical-support/activities', ['kind' => 'lesson', 'title' => 'Working safely inside a PC', 'summary' => 'Antistatic strap and power off.', 'outcomes' => ['TS-2.2']])
            ->assertCreated()->assertJsonPath('data.code', 'TS-L01')->assertJsonPath('data.status', 'draft')->json('data.id');
    }

    /** @param array<string, mixed> $json */
    private static function aiAnswer(array $json): array
    {
        return ['content' => [['type' => 'text', 'text' => 'Here you go: '.json_encode($json)]]];
    }

    private const BLOCKS = [
        ['type' => 'narration', 'script' => 'Hi! Today you learn to work safely inside a PC.'],
        ['type' => 'keypoints', 'items' => ['Switch off and unplug', 'Wear an antistatic strap']],
        ['type' => 'check', 'prompt' => 'What do you do first?', 'options' => ['Open the case', 'Switch off and unplug'], 'answer' => 1, 'explain' => 'Power can hurt you and the PC.', 'outcome' => 'TS-2.2'],
    ];

    public function test_ai_writes_the_presenter_intro_from_the_lesson_and_saves_nothing(): void
    {
        $id = $this->lesson();
        $this->hq('PATCH', "/activities/{$id}", ['blocks' => self::BLOCKS])->assertOk();
        Http::fake(['api.anthropic.com/*' => Http::response(self::aiAnswer(['script' => "Hi, I'm Sipho.\n\nToday you learn to open a PC safely."]))]);
        $this->hq('POST', "/activities/{$id}/avatar-script", ['presenter' => 'sipho'])->assertOk()
            ->assertJsonPath('data.script', "Hi, I'm Sipho. Today you learn to open a PC safely.");
        Http::assertSent(function (HttpRequest $r): bool {
            $body = (string) json_encode($r->data());

            return str_contains($body, 'You are Sipho') && str_contains($body, 'Wear an antistatic strap') && ! str_contains($body, '@');
        });
        $this->assertAudited('activities.avatar_script_drafted');
        // The author decides: nothing is added to the lesson until they save.
        $this->assertCount(3, (array) $this->hq('GET', "/activities/{$id}")->json('data.draft.blocks'));
        $this->hq('POST', "/activities/{$id}/avatar-script", ['presenter' => 'bob'])->assertUnprocessable();
    }

    public function test_ai_drafts_a_lesson_from_its_outcomes_and_only_programme_content_is_sent(): void
    {
        $id = $this->lesson();
        Http::fake(['api.anthropic.com/*' => Http::response(self::aiAnswer(['blocks' => [...self::BLOCKS, ['type' => 'video', 'asset_id' => 'x', 'text' => 'not allowed from AI']]]))]);
        $this->hq('POST', "/activities/{$id}/ai-draft")->assertOk()->assertJsonCount(3, 'data.draft.blocks')
            ->assertJsonPath('data.draft.blocks.2.answer', 1)->assertJsonPath('data.review.en', 'ai')->assertJsonPath('data.problems', []);
        Http::assertSent(function (HttpRequest $r): bool {
            $body = (string) json_encode($r->data());

            return $r->hasHeader('x-api-key', 'test-key') && str_contains($body, 'TS-2.2') && ! str_contains($body, '@') && $r['model'] === 'claude-test';
        });
        $this->assertAudited('activities.ai_drafted');

        config(['services.anthropic.key' => '']);
        $this->hq('POST', "/activities/{$id}/ai-draft")->assertUnprocessable()->assertJsonPath('errors.ai.0', 'AI drafting is not set up: add ANTHROPIC_API_KEY.');
    }

    public function test_translations_are_drafted_reviewed_and_only_reviewed_ones_reach_learners(): void
    {
        $id = $this->lesson();
        $this->hq('PATCH', "/activities/{$id}", ['blocks' => self::BLOCKS])->assertOk();
        $blocks = $this->hq('GET', "/activities/{$id}")->json('data.draft.blocks');
        $zu = [];
        foreach ($blocks as $b) {
            $zu[$b['id']] = match ($b['type']) {
                'narration' => ['script' => 'Sawubona! Namuhla ufunda ukusebenza ngokuphepha ngaphakathi kwe-PC.', 'answer' => 0],
                'keypoints' => ['items' => ['Cisha bese ukhipha ugesi', 'Gqoka i-antistatic strap']],
                default => ['prompt' => 'Wenzani kuqala?', 'options' => ['Vula ikesi', 'Cisha bese ukhipha ugesi'], 'explain' => 'Ugesi ungakulimaza.'],
            };
        }
        Http::fake(['api.anthropic.com/*' => Http::response(self::aiAnswer(['blocks' => $zu]))]);
        $res = $this->hq('POST', "/activities/{$id}/translate", ['locales' => ['zu']])->assertOk()->assertJsonPath('data.review.zu', 'ai');
        $this->assertArrayNotHasKey('answer', $res->json("data.draft.i18n.zu.{$blocks[0]['id']}")); // only text fields can be translated

        $this->hq('POST', "/activities/{$id}/publish", [], $this->publisher)->assertUnprocessable()
            ->assertJsonPath('errors.publish.0', 'A subject expert must review the English lesson before it is published.');
        $this->hq('POST', "/activities/{$id}/review", ['locale' => 'en', 'reviewed' => true])->assertForbidden(); // authors cannot review
        $this->hq('POST', "/activities/{$id}/review", ['locale' => 'en', 'reviewed' => true], $this->reviewer)->assertOk()->assertJsonPath('data.review.en', 'reviewed');
        $this->hq('POST', "/activities/{$id}/publish", [], $this->reviewer)->assertForbidden(); // reviewers cannot publish
        $this->hq('POST', "/activities/{$id}/publish", [], $this->publisher)->assertOk()->assertJsonPath('data.status', 'published')->assertJsonPath('data.content_version', 1);

        $a = Activity::query()->findOrFail($id);
        $this->assertArrayHasKey('zu', $a->content['i18n']); // kept for the reviewer ...
        $this->assertSame('Hi! Today you learn to work safely inside a PC.', LessonContent::localise($a->content, 'zu')[0]['script']); // ... but learners get English until it is reviewed
        $this->assertSame('linked', DB::table('outcome_coverage')->where('outcome_code', 'TS-2.2')->where('channel', 'course')->value('status'));

        // Review isiZulu and publish again: learners now get it, and the content version goes up.
        $this->hq('POST', "/activities/{$id}/review", ['locale' => 'zu', 'reviewed' => true], $this->reviewer)->assertOk();
        $this->hq('POST', "/activities/{$id}/publish", [], $this->publisher)->assertOk()->assertJsonPath('data.content_version', 2);
        $this->assertStringStartsWith('Sawubona', LessonContent::localise(Activity::query()->findOrFail($id)->content, 'zu')[0]['script']);
    }

    public function test_changing_the_english_text_clears_every_review(): void
    {
        $id = $this->lesson();
        $this->hq('PATCH', "/activities/{$id}", ['blocks' => self::BLOCKS]);
        $this->hq('POST', "/activities/{$id}/review", ['locale' => 'en', 'reviewed' => true], $this->reviewer)->assertJsonPath('data.review.en', 'reviewed');
        $blocks = $this->hq('GET', "/activities/{$id}")->json('data.draft.blocks');
        $blocks[0]['script'] = 'Changed';
        $this->hq('PATCH', "/activities/{$id}", ['blocks' => $blocks])->assertOk()->assertJsonPath('data.review', []);
    }

    public function test_publishing_checks_the_lesson_is_complete(): void
    {
        $id = $this->lesson();
        $this->hq('PATCH', "/activities/{$id}", ['blocks' => [['type' => 'check', 'prompt' => 'Q?', 'options' => ['A'], 'answer' => 3], ['type' => 'try', 'activity_code' => 'TS-S99']]])
            ->assertOk()->assertJsonCount(1, 'data.problems');
        $this->hq('POST', "/activities/{$id}/review", ['locale' => 'en', 'reviewed' => true], $this->reviewer);
        $errors = $this->hq('POST', "/activities/{$id}/publish", [], $this->publisher)->assertUnprocessable()->json('errors.publish');
        $this->assertSame(['Block 1: a check needs a question, at least two answers, the right one marked, and why it is right.', 'The simulator TS-S99 does not exist in this programme.'], $errors);
    }

    public function test_uploads_are_checked_by_real_type_and_size_and_stored_once(): void
    {
        Storage::fake('public');
        $png = UploadedFile::fake()->image('strap.png', 400, 300);
        $first = $this->hq('POST', '/content-assets', ['kind' => 'image', 'file' => $png])->assertCreated()->json('data.id');
        $this->assertSame($first, $this->hq('POST', '/content-assets', ['kind' => 'image', 'file' => $png])->json('data.id'));
        $this->hq('POST', '/content-assets', ['kind' => 'image', 'file' => UploadedFile::fake()->create('virus.png', 10, 'application/x-msdownload')])->assertUnprocessable();
        $this->hq('POST', '/content-assets', ['kind' => 'image', 'file' => UploadedFile::fake()->image('huge.jpg')->size(900)])->assertUnprocessable()
            ->assertJsonPath('errors.file.0', "The file is too big for learners' phones. Keep it under 400 KB.");
    }

    public function test_lessons_carry_forward_when_a_new_programme_version_is_published(): void
    {
        $id = $this->lesson();
        $old = ProgrammeVersion::query()->whereHas('programme', fn ($q) => $q->where('code', 'technical-support'))->where('status', 'published')->firstOrFail();
        $new = $old->replicate();
        $new->number = $old->number + 1;
        $new->status = 'in_review';
        $new->save();
        foreach (DB::table('outcomes')->where('programme_version_id', $old->id)->where('code', '<>', 'TS-2.2')->get() as $o) {
            DB::table('outcomes')->insert(['id' => (string) Str::uuid(), 'programme_version_id' => $new->id, 'duty_area_id' => $o->duty_area_id, 'code' => $o->code, 'position' => $o->position, 'statement' => $o->statement, 'created_at' => now(), 'updated_at' => now()]);
        }
        app(TenantContext::class)->runAs(null, fn () => app(ProgrammeVersions::class)->publish($new), platform: true);

        $copy = Activity::query()->where('programme_version_id', $new->id)->where('code', 'TS-L01')->firstOrFail();
        $this->assertSame([], $copy->outcomeCodes()); // TS-2.2 was removed in the new version
        $this->assertTrue(Activity::query()->whereKey($id)->exists()); // learners on the old version keep theirs
        $this->assertSame(1, LessonStudio::carryForward($old, $new) + 1); // running again copies nothing more
    }

    public function test_providers_cannot_reach_the_studio(): void
    {
        [, $admin] = $this->person($this->ubuntu, 'tp_admin');
        $this->fresh()->getJson($this->url('/platform/programmes/technical-support/activities'), $this->bearer($admin))->assertStatus(404);
    }

    public function test_a_check_can_carry_a_fix_it_hint_that_is_translatable(): void
    {
        [$blocks, $problems] = LessonContent::clean([['type' => 'check', 'prompt' => 'First?', 'options' => ['Open it', 'Unplug it'], 'answer' => 1, 'explain' => 'Power first.', 'hint' => str_repeat('x', 300)]]);
        $this->assertSame([], $problems);
        $this->assertSame(200, mb_strlen($blocks[0]['hint']));
        $this->assertContains('hint', LessonContent::TEXT_FIELDS['check']);
    }

    public function test_ss2_the_programmes_own_material_is_shown_and_given_to_ai_drafts(): void
    {
        $id = $this->lesson();
        $this->hq('GET', "/activities/{$id}/material")->assertOk()->assertJsonPath('data', []);
        $statement = (string) DB::table('outcomes')->where('code', 'TS-2.2')->value('statement');
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        $guide = "  | Qualification: Technical Support | Doc Type: Learner Guide |\n\nContents ........................ 4\n\n"
            ."In the workshop: {$statement}. Always wear the antistatic strap and switch off at the wall before you open the case, then check twice.\n\n"
            .'Customer care means greeting the customer by name, listening without interrupting and writing the fault on the job card clearly every time.';
        app(TenantContext::class)->runAs(null, fn () => ProgrammeSource::query()->create(['programme_id' => $programme, 'module' => null, 'kind' => 'learner_guide',
            'filename' => 'TS Learner Guide.pdf', 'path' => null, 'sha256' => str_repeat('a', 64), 'words' => 60, 'text' => $guide]), platform: true);

        $material = $this->hq('GET', "/activities/{$id}/material")->assertOk()->json('data');
        $this->assertCount(1, $material);
        $this->assertSame('TS Learner Guide.pdf', $material[0]['filename']);
        $this->assertStringContainsString('antistatic strap', $material[0]['text']);
        $this->assertStringNotContainsString('Customer care', $material[0]['text']);
        $this->assertStringNotContainsString('Qualification', $material[0]['text']);

        Http::fake(['api.anthropic.com/*' => Http::response(self::aiAnswer(['blocks' => self::BLOCKS]))]);
        $this->hq('POST', "/activities/{$id}/ai-draft")->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_contains((string) json_encode($r->data()), "provider's own material") && str_contains((string) json_encode($r->data()), 'switch off at the wall'));
    }

    /** U6-3: a lesson's bank questions name the page of the material they test; a bank question that doesn't is left out. */
    public function test_u6_3_bank_questions_name_their_page_and_unsourced_ones_are_left_out(): void
    {
        $id = $this->lesson();
        $statement = (string) DB::table('outcomes')->where('code', 'TS-2.2')->value('statement');
        $programme = (string) DB::table('programmes')->where('code', 'technical-support')->value('id');
        app(TenantContext::class)->runAs(null, fn () => ProgrammeSource::query()->create(['programme_id' => $programme, 'module' => null, 'kind' => 'workbook',
            'filename' => 'TS Workbook.docx', 'path' => null, 'sha256' => str_repeat('f', 64), 'words' => 60, 'text' => "Activity 3.1: {$statement}. Switch off at the wall and wear the antistatic strap before you open the case."]), platform: true);
        $check = fn (string $p, bool $bank, ?array $src) => ['type' => 'check', 'prompt' => $p, 'options' => ['Wall', 'Live'], 'answer' => 0, 'explain' => 'Safe.', 'outcome' => 'TS-2.2', 'bank' => $bank] + ($src ? ['source' => $src] : []);
        $blocks = [['type' => 'text', 'body' => 'Switch off first.'], $check('In the lesson?', false, null), $check('Bank with page?', true, ['file' => 'TS Workbook.docx', 'where' => 'Activity 3.1']), $check('Bank without page?', true, null)];
        Http::fake(['api.anthropic.com/*' => Http::response(self::aiAnswer(['blocks' => $blocks]))]);
        $this->hq('POST', "/activities/{$id}/ai-draft")->assertOk();
        $saved = app(TenantContext::class)->runAs(null, fn () => LessonStudio::draftOf(Activity::query()->findOrFail($id))['blocks'], platform: true);
        $checks = array_values(array_filter($saved, fn ($b) => $b['type'] === 'check'));
        $this->assertSame(['In the lesson?', 'Bank with page?'], array_column($checks, 'prompt'));
        $this->assertEquals(['file' => 'TS Workbook.docx', 'where' => 'Activity 3.1'], $checks[1]['source']);
    }

    public function test_p3_2_teaching_coverage_counts_each_outcomes_lessons_questions_and_simulators(): void
    {
        $id = $this->lesson();
        $bank = fn (int $n) => ['type' => 'check', 'prompt' => "Bank {$n}?", 'options' => ['Yes', 'No'], 'answer' => 0, 'explain' => 'Because.', 'outcome' => 'TS-2.2', 'bank' => true];
        $this->hq('PATCH', "/activities/{$id}", ['blocks' => [...self::BLOCKS, $bank(1), $bank(2)]])->assertOk();
        $data = $this->hq('GET', '/programmes/technical-support/teaching')->assertOk()->json('data');
        $row = collect($data['outcomes'])->firstWhere('code', 'TS-2.2');
        $this->assertSame(['Working safely inside a PC'], array_column($row['lessons'], 'title'));
        $this->assertSame(3, $row['questions']);
        $this->assertSame(10, $data['target']);
        $this->assertGreaterThanOrEqual(1, $data['summary']['lessons']);
        $this->assertSame(0, $data['summary']['banked']);
        $this->assertSame(count($data['outcomes']), $data['summary']['outcomes']);
    }

    /** @return list<array<string, mixed>> */
    private static function classroomScenes(): array
    {
        $say = fn (int $n) => implode(' ', array_fill(0, $n, 'word'));

        return [
            ['kind' => 'presenter', 'layout' => 'title', 'title' => 'Working safely inside a PC', 'points' => ['Technical Support'], 'say' => 'Sawubona, I am Sipho. '.$say(90)],
            ['kind' => 'slide', 'layout' => 'steps', 'title' => 'The safe sequence', 'points' => ['Shut down', 'Unplug', 'Drain', 'Strap'], 'say' => $say(140)],
            ['kind' => 'slide', 'layout' => 'mistakes', 'title' => 'Common mistakes', 'points' => ['Standby is not off'], 'details' => ['Unplug it'], 'say' => $say(120)],
            ['kind' => 'slide', 'layout' => 'check', 'title' => 'What do you do first?', 'points' => ['Open the case', 'Unplug'], 'answer' => 1, 'say' => $say(40)],
            ['kind' => 'presenter', 'layout' => 'title', 'title' => 'Key points', 'points' => [], 'say' => $say(90)],
        ];
    }

    public function test_v1_classroom_video_script_estimate_balance_check_and_one_video_into_the_lesson(): void
    {
        Storage::fake('public');
        $id = $this->lesson();
        $this->hq('PATCH', "/activities/{$id}", ['blocks' => self::BLOCKS])->assertOk();

        // Write with AI: the whole script goes into a classroom block at the top.
        Http::fake(['api.anthropic.com/*' => Http::response(self::aiAnswer(['scenes' => self::classroomScenes()]))]);
        $draft = $this->hq('POST', "/activities/{$id}/classroom-script", ['presenter' => 'sipho'])->assertOk()->json('data.draft.blocks');
        $this->assertSame('classroom', $draft[0]['type']);
        $this->assertCount(5, $draft[0]['scenes']);
        $this->assertSame(1, $draft[0]['scenes'][3]['answer']);
        Http::assertSent(fn (HttpRequest $r) => str_contains((string) json_encode($r->data()), 'Wear an antistatic strap'));
        $block = $draft[0]['id'];

        // No HeyGen key: the estimate says so and nothing can start.
        $this->hq('GET', "/activities/{$id}/classroom-video?block_id={$block}")->assertOk()->assertJsonPath('data.configured', false)->assertJsonPath('data.enough', false);

        // With a key: presenter seconds at $0.10, slide seconds at $0.0333; the live balance decides.
        [$hqUser, $hq] = $this->person(null, 'super_admin', ['email' => 'zanele@hq.test']);
        $this->hq('PUT', '/settings/avatar', ['key' => 'hg_test_key_1234567890', 'sipho' => 'av1|vo1'], $hq)->assertOk();
        $balances = [0.5, 0.5, 100.0, 100.0, 98.2];
        Http::fake([
            'api.heygen.com/v3/users/me' => function () use (&$balances) {
                return Http::response(['data' => ['wallet' => ['remaining_balance' => array_shift($balances) ?? 98.2, 'currency' => 'usd']]]);
            },
            'api.heygen.com/v3/avatars/looks/av1' => Http::response(['data' => ['id' => 'av1', 'avatar_type' => 'digital_twin', 'supported_api_engines' => ['avatar_iii', 'avatar_iv']]]),
            'api.heygen.com/v3/assets' => Http::response(['data' => ['asset_id' => 'img1', 'url' => 'https://x', 'mime_type' => 'image/png', 'size_bytes' => 1]]),
            'api.heygen.com/v3/videos' => Http::response(['data' => ['video_id' => 'vid1']]),
            'api.heygen.com/v3/videos/vid1' => Http::response(['data' => ['status' => 'completed', 'video_url' => 'https://files.heygen.test/vid1.mp4', 'duration' => 512.4, 'subtitle_url' => 'https://files.heygen.test/vid1.srt']]),
            'files.heygen.test/vid1.srt' => Http::response("1\n00:00:00,000 --> 00:00:03,500\nSawubona, I am Sipho.\n", 200, ['Content-Type' => 'text/plain']),
            'files.heygen.test/*' => Http::response((string) file_get_contents(base_path('tests/Fixtures/tiny.mp4')), 200, ['Content-Type' => 'video/mp4']),
        ]);
        $e = $this->hq('GET', "/activities/{$id}/classroom-video?block_id={$block}")->assertOk()->json('data');
        $this->assertSame([true, false], [$e['configured'], $e['enough']]);
        $this->assertGreaterThan(60, $e['presenter_seconds']);
        $this->assertGreaterThan(100, $e['slide_seconds']);
        $this->assertStringContainsString('Your HeyGen balance is not sufficient', (string) $e['message']);
        // V-1d: HeyGen's published rate for this look (a digital twin on Avatar III: $0.0167/s) plus speech for the slides.
        $this->assertSame(['avatar_iii', 'digital_twin', 0.0167], [$e['engine'], $e['look'], $e['rates']['presenter']]);
        $this->assertEqualsWithDelta($e['presenter_seconds'] * 0.0167 + $e['slide_seconds'] * 0.000333, $e['cost'], 0.05);
        $this->hq('POST', "/activities/{$id}/classroom-video", ['block_id' => $block])->assertUnprocessable()->assertJsonValidationErrors('balance');

        // Enough balance: slides are drawn and uploaded, one studio video starts, and the MP4 lands in the lesson.
        Queue::fake();
        $this->hq('POST', "/activities/{$id}/classroom-video", ['block_id' => $block])->assertAccepted();
        $this->hq('POST', "/activities/{$id}/classroom-video", ['block_id' => $block])->assertUnprocessable(); // already being made: never pays twice
        app()->call([new MakeClassroomVideo($id, $block, $hqUser->id), 'handle']);
        $next = Queue::pushed(MakeClassroomVideo::class)->last();
        $this->assertSame(['vid1', 1, 100.0], [$next->videoId, $next->polls, $next->balanceBefore]);
        Http::assertSent(function (HttpRequest $r): bool {
            $d = $r->data();
            if (! str_ends_with($r->url(), '/v3/videos') || ($d['type'] ?? '') !== 'studio') {
                return false;
            }

            // V-3: slides are moving clips when the server has ffmpeg (HeyGen fits them to the voice), still images otherwise.
            $slide = SlideClips::available() ? 'video' : 'image';

            return array_column($d['scenes'], 'type') === ['avatar_video', $slide, $slide, $slide, 'avatar_video']
                && $d['scenes'][0]['input']['avatar_id'] === 'av1' && $d['scenes'][0]['input']['engine']['type'] === 'avatar_iii' && $d['scenes'][1]['voice_id'] === 'vo1' && $d['scenes'][1]['source']['asset_id'] === 'img1'
                && ($slide === 'image' || $d['scenes'][1]['playback']['mode'] === 'fit_to_scene');
        });
        app()->call([$next, 'handle']);
        $made = collect((array) $this->hq('GET', "/activities/{$id}")->assertOk()->json('data.draft.blocks'))->firstWhere('type', 'classroom');
        $this->assertNotNull($made['video_asset_id']);
        $this->assertSame(512, $made['seconds']);
        // V-2: captions (WebVTT from HeyGen's subtitles) and, where the server has ffmpeg, a 360p low-data copy.
        $this->assertNotNull($made['captions_asset_id']);
        $vtt = $this->hq('GET', "/activities/{$id}")->json("data.assets.{$made['captions_asset_id']}");
        $this->assertSame('caption', $vtt['kind']);
        trim((string) shell_exec('command -v ffmpeg')) !== '' && $this->assertNotNull($made['low_asset_id']);
        $this->assertSame('ready', $this->hq('GET', "/activities/{$id}")->json("data.videos.{$block}.status"));
        $this->assertEquals(1.8, $this->hq('GET', "/activities/{$id}")->json("data.videos.{$block}.cost"));
        $this->assertAudited('activities.classroom_video_made');
        // The real cost teaches later estimates: the next one is scaled to match what HeyGen really charged.
        $after = $this->hq('GET', "/activities/{$id}/classroom-video?block_id={$block}")->json('data');
        $this->assertSame(1, $after['calibrated']);
        $this->assertGreaterThan($e['cost'], $after['cost']);
    }

    public function test_v2_classroom_videos_for_a_whole_programme_with_totals_and_one_balance_check(): void
    {
        $id = $this->lesson();
        Http::fake(['api.anthropic.com/*' => Http::response(self::aiAnswer(['scenes' => self::classroomScenes()]))]);
        $this->hq('POST', "/activities/{$id}/classroom-script", ['presenter' => 'sipho'])->assertOk();
        app(TenantContext::class)->runAs(null, fn () => Activity::query()->whereKey($id)->update(['status' => 'published']), platform: true);

        // No key: the overview still lists the lessons, with what is left to make, but nothing can start.
        $o = $this->hq('GET', '/programmes/technical-support/classroom-videos')->assertOk()->json('data');
        $row = collect($o['lessons'])->firstWhere('id', $id);
        $this->assertSame('script', $row['state']);
        $this->assertSame(1, $o['to_make']['videos']);
        $this->assertFalse($o['to_make']['enough']);
        $this->hq('POST', '/programmes/technical-support/classroom-videos')->assertUnprocessable();

        // Write all: lessons with no script are queued for the AI, the one with a script is left alone.
        Queue::fake();
        $w = $this->hq('POST', '/programmes/technical-support/classroom-videos/scripts', ['presenter' => 'thandi'])->assertAccepted()->json('data');
        Queue::assertPushed(WriteClassroomScript::class, $w['queued']);
        Queue::assertNotPushed(WriteClassroomScript::class, fn ($j) => $j->activityId === $id);

        // Make all: one balance check against the total; then one video per lesson with a script.
        [, $hq] = $this->person(null, 'super_admin', ['email' => 'zanele@hq.test']);
        $this->hq('PUT', '/settings/avatar', ['key' => 'hg_test_key_1234567890', 'sipho' => 'av1|vo1', 'thandi' => 'av2|vo2'], $hq)->assertOk();
        Http::fake(['api.heygen.com/v3/users/me' => Http::response(['data' => ['wallet' => ['remaining_balance' => 50, 'currency' => 'usd']]]),
            'api.heygen.com/*' => Http::response(['data' => []])]);
        $m = $this->hq('POST', '/programmes/technical-support/classroom-videos')->assertAccepted()->json('data');
        $this->assertSame(1, $m['started']);
        Queue::assertPushed(MakeClassroomVideo::class, 1);
        $this->assertSame('making', collect($m['lessons'])->firstWhere('id', $id)['state']);
        $this->hq('POST', '/programmes/technical-support/classroom-videos')->assertUnprocessable(); // nothing left to start
        $this->assertSame("WEBVTT\n\n1\n00:00:00.000 --> 00:00:03.500\nHi.\n", MakeClassroomVideo::toVtt("1\r\n00:00:00,000 --> 00:00:03,500\r\nHi."));
    }
}
