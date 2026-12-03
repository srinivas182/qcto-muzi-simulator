<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Jobs\MakeSpeech;
use App\Learning\ActivityCatalogue;
use App\Learning\LearnContent;
use App\Learning\ScenarioContent;
use App\Models\ProgrammeVersion;
use App\Programmes\GuideImporter;
use App\Speech\AzureSpeech;
use App\Speech\Speech;
use App\Speech\SpeechTexts;
use App\Tenancy\TenantContext;
use Database\Seeders\Demo\CellphoneRepairScenarios;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Access\AccessTestCase;

/** Sprint W2.2: South African voices, keys write-only in HQ Settings, each clip made once and reused. */
final class SpeechTest extends AccessTestCase
{
    private const AZURE_KEY = 'azureKEY0123456789abcdefWXYZ';

    private const RS_KEY = 'rs-key-0123456789-LMNO';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake((string) config('content.disk'));
        config(['speech.azure.key' => '', 'speech.readspeaker.key' => '']);
    }

    public function test_hq_saves_the_voice_keys_encrypted_tests_a_voice_and_never_sees_the_key_again(): void
    {
        [, $admin] = $this->person(null, 'super_admin');
        [, $designer] = $this->person(null, 'scenario_designer');
        $url = $this->url('/platform/settings/voices', self::HQ);

        $this->fresh()->getJson($url, $this->bearer($admin))->assertOk()
            ->assertJsonPath('data.azure.configured', false)->assertJsonPath('data.voices.zu.ready', false)
            ->assertJsonPath('data.voices.zu.female', 'zu-ZA-ThandoNeural')->assertJsonPath('data.voices.xh.provider', 'readspeaker');
        $this->fresh()->putJson($url, ['azure_key' => self::AZURE_KEY], $this->bearer($designer))->assertForbidden();

        $saved = $this->fresh()->putJson($url, ['azure_key' => self::AZURE_KEY, 'readspeaker_key' => self::RS_KEY, 'lexicon' => ['en' => "IMEI = I M E I\nnot a line\nNomsa = Nom-sa"]], $this->bearer($admin))->assertOk()->json('data');
        $this->assertSame(['WXYZ', 'LMNO', 'southafricanorth'], [$saved['azure']['last4'], $saved['readspeaker']['last4'], $saved['azure']['region']]);
        $this->assertTrue($saved['voices']['en']['ready'] && $saved['voices']['xh']['ready']);
        $this->assertSame("IMEI = I M E I\nNomsa = Nom-sa", $saved['voices']['en']['lexicon']);
        $this->assertStringNotContainsString(self::AZURE_KEY, (string) json_encode($saved));
        $this->assertStringNotContainsString('0123456789abcdef', (string) DB::table('platform_settings')->where('key', AzureSpeech::SETTING_KEY)->value('value'));

        // Test the voice: isiZulu goes to Azure with the key and the right voice; isiXhosa to ReadSpeaker.
        $refuse = false;
        Http::fake([
            '*.tts.speech.microsoft.com/*' => function () use (&$refuse) {
                return $refuse ? Http::response('Unauthorized', 401) : Http::response('ID3-azure-mp3', 200, ['Content-Type' => 'audio/mpeg']);
            },
            'tts.readspeaker.com/*' => Http::response('ID3-rs-mp3', 200, ['Content-Type' => 'audio/mpeg']),
        ]);
        $this->fresh()->postJson("{$url}/test", ['lang' => 'zu'], $this->bearer($admin))->assertOk()->assertJsonPath('data.ok', true);
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://southafricanorth.tts.speech.microsoft.com/') && $r->header('Ocp-Apim-Subscription-Key') === [self::AZURE_KEY]
            && str_contains($r->body(), 'zu-ZA-ThandoNeural') && str_contains($r->body(), 'Sawubona'));
        $this->fresh()->postJson("{$url}/test", ['lang' => 'xh'], $this->bearer($admin))->assertOk()->assertJsonPath('data.ok', true);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'tts.readspeaker.com') && $r['voice'] === 'Zoleka' && $r['lang'] === 'xh_za' && $r['key'] === self::RS_KEY);

        // A refused key is reported plainly.
        $refuse = true;
        $this->fresh()->postJson("{$url}/test", ['lang' => 'af'], $this->bearer($admin))->assertOk()
            ->assertJsonPath('data.ok', false)->assertJsonPath('data.message', 'Azure Speech refused the key: check the key and its region.');
    }

    public function test_a_clip_is_made_once_with_the_pronunciation_list_and_counted_for_the_month(): void
    {
        [$admin] = $this->person(null, 'super_admin');
        config(['speech.azure.key' => self::AZURE_KEY]);
        $speech = app(Speech::class);
        app(TenantContext::class)->runAs(null, fn () => $speech->saveLexicon('en', 'IMEI = I M E I', $admin), platform: true); // audited, as HQ
        Http::fake(['*.tts.speech.microsoft.com/*' => Http::response('ID3-mp3', 200, ['Content-Type' => 'audio/mpeg'])]);

        $url = $speech->clip('Write down the IMEI number.', 'en');
        $again = $speech->clip('Write down  the IMEI number. ', 'en'); // same sentence, extra spaces
        $this->assertNotNull($url);
        $this->assertSame($url, $again);
        Http::assertSentCount(1); // made once, reused after that
        Http::assertSent(fn ($r) => str_contains($r->body(), 'Write down the I M E I number.') && str_contains($r->body(), 'en-ZA-LeahNeural'));
        $this->assertSame(['chars' => 30, 'clips' => 1], $speech->usageThisMonth()['azure']);
        Storage::disk((string) config('content.disk'))->assertExists((string) DB::table('speech_clips')->value('path'));

        // A man's voice for a male customer is a different clip; isiXhosa without a key has no clip (device voice).
        $speech->clip('Write down the IMEI number.', 'en', 'male');
        Http::assertSent(fn ($r) => str_contains($r->body(), 'en-ZA-LukeNeural'));
        $this->assertNull($speech->clip('Molo', 'xh'));
        $this->assertNull($speech->existing('Never made', 'en'));
    }

    public function test_publishing_a_simulator_voices_its_instructions_and_customer_lines(): void
    {
        config(['speech.azure.key' => self::AZURE_KEY]);
        Http::fake(['*.tts.speech.microsoft.com/*' => Http::response('ID3-mp3', 200, ['Content-Type' => 'audio/mpeg'])]);
        app(GuideImporter::class)->import(publish: true);
        $s = CellphoneRepairScenarios::ALL[0]; // booking in, at the counter: six instructions and six customer lines
        // Publishing it is enough: the voices are made in the background (the test queue runs it straight away).
        $activity = app(TenantContext::class)->runAs(null, function () use ($s) {
            $version = ProgrammeVersion::query()->whereHas('programme', fn ($q) => $q->where('code', 'cellphone-repair'))->where('status', 'published')->firstOrFail();
            $catalogue = app(ActivityCatalogue::class);
            $a = $catalogue->create($version, ['kind' => 'scenario', 'code' => $s['code'], 'title' => $s['title'], 'summary' => $s['summary'], 'minutes' => $s['minutes'], 'weight' => $s['weight'],
                'content' => ScenarioContent::clean($s['content'])[0] + ['i18n' => [], 'review' => []]], $s['outcomes']);

            return $catalogue->publish($a);
        }, platform: true);

        $this->assertSame(12, DB::table('speech_clips')->where('lang', 'en')->count());
        Http::assertSent(fn ($r) => str_contains($r->body(), 'I dropped my phone'));
        // Running it again makes nothing new.
        (new MakeSpeech((string) $activity->id))->handle(app(Speech::class), app(TenantContext::class));
        Http::assertSentCount(12);
    }

    public function test_learners_get_the_clips_that_exist_for_each_instruction_and_line_in_the_customers_voice(): void
    {
        config(['speech.azure.key' => self::AZURE_KEY]);
        Http::fake(['*.tts.speech.microsoft.com/*' => Http::response('ID3-mp3', 200, ['Content-Type' => 'audio/mpeg'])]);
        [$content] = ScenarioContent::clean(['scene' => 'phone-call', 'voice' => 'male', 'pass_mark' => 70, 'steps' => [
            ['id' => 'greet', 'type' => 'choose', 'moment' => 'greet', 'line' => 'Hello, my printer is broken.', 'prompt' => 'Greet him.', 'answer' => 0, 'options' => ['Good morning!', 'What?']],
            ['id' => 'close', 'type' => 'choose', 'moment' => 'close', 'line' => 'Thanks.', 'prompt' => 'Close the call.', 'answer' => 0, 'options' => ['Pleasure!', 'Bye.']],
        ]]);
        $this->assertSame('male', $content['voice']);
        $this->assertSame('male', ScenarioContent::localise($content, 'zu')['voice']);
        $speech = app(Speech::class);
        $speech->clip('Hello, my printer is broken.', 'en', 'male');
        $speech->clip('Greet him.', 'en');

        $audio = LearnContent::audio($content, 'en');
        $this->assertStringStartsWith('/storage/speech/en/', (string) $audio['greet']['line']); // same-site on every provider address
        $this->assertStringEndsWith('.mp3', (string) $audio['greet']['line']);
        $this->assertStringEndsWith('.mp3', (string) $audio['greet']['prompt']);
        $this->assertArrayNotHasKey('close', $audio); // nothing made for it yet: the device voice reads it
        // A woman's clip of the same line is not the customer's voice, so it is not served.
        $this->assertNull(LearnContent::audio(['voice' => 'female'] + $content, 'en')['greet']['line'] ?? null);
    }

    public function test_lessons_are_read_in_pieces_without_markdown_and_served_only_when_every_piece_exists(): void
    {
        config(['speech.azure.key' => self::AZURE_KEY]);
        Http::fake(['*.tts.speech.microsoft.com/*' => Http::response('ID3-mp3', 200, ['Content-Type' => 'audio/mpeg'])]);
        $this->assertSame('Switch it off first. See the guide.', SpeechTexts::plain("## Switch it **off** first.\n- See the [guide](https://x.test)."));
        $this->assertSame(['Which tool? Spudger. Hammer.'], SpeechTexts::blockPieces(['type' => 'check', 'prompt' => 'Which tool?', 'options' => ['Spudger', 'Hammer']]));
        $this->assertSame([], SpeechTexts::blockPieces(['type' => 'narration', 'script' => 'Recorded.', 'audio_asset_id' => 'abc']));
        $long = str_repeat('This sentence is about forty characters. ', 40); // about 1,640 characters
        $pieces = SpeechTexts::pieces($long);
        $this->assertGreaterThan(2, count($pieces));
        $this->assertTrue(collect($pieces)->every(fn (string $p) => mb_strlen($p) <= SpeechTexts::PIECE && str_ends_with($p, '.')));
        $this->assertSame(trim(preg_replace('/\s+/', ' ', $long)), implode(' ', $pieces));

        $blocks = [['id' => 'a', 'type' => 'text', 'body' => 'Short **one**.'], ['id' => 'b', 'type' => 'text', 'body' => $long], ['id' => 'c', 'type' => 'image', 'asset_id' => 'x', 'alt' => 'A bench']];
        $speech = app(Speech::class);
        $speech->clip('Short one.', 'en');
        $speech->clip($pieces[0], 'en');
        $this->assertSame(['a'], array_keys(LearnContent::lessonAudio($blocks, 'en'))); // b is half made: device voice
        foreach ($pieces as $p) {
            $speech->clip($p, 'en');
        }
        $audio = LearnContent::lessonAudio($blocks, 'en');
        $this->assertSame(['a', 'b'], array_keys($audio));
        $this->assertCount(count($pieces), $audio['b']);
    }
}
