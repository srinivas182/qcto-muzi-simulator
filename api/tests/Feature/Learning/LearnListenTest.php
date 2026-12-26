<?php

declare(strict_types=1);

namespace Tests\Feature\Learning;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Access\AccessTestCase;

/** M1: a learner says a simulator reply in the phone app; the words come back as text and nothing is stored. */
final class LearnListenTest extends AccessTestCase
{
    public function test_a_learner_speaks_a_reply_it_comes_back_as_text_and_the_audio_is_not_kept(): void
    {
        [, $learner] = $this->person($this->ubuntu, 'learner');
        $listen = $this->url('/learn/listen');
        $audio = fn () => ['audio' => UploadedFile::fake()->createWithContent('reply.m4a', "\0\0\0\x18ftypM4A AAC-AUDIO")];

        // Without a speech key: a clear message, and the learner taps the reply instead.
        config(['speech.azure.key' => '']);
        $this->fresh()->post($listen, $audio() + ['locale' => 'en'], $this->bearer($learner) + ['Accept' => 'application/json'])->assertUnprocessable();

        config(['speech.azure.key' => 'azure-key-1234']);
        Http::fake(['*.api.cognitive.microsoft.com/speechtotext/*' => Http::response(['combinedPhrases' => [['text' => 'Good morning, service desk']]])]);
        $this->fresh()->post($listen, $audio() + ['locale' => 'en'], $this->bearer($learner) + ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.text', 'Good morning, service desk');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'transcriptions:transcribe') && str_contains((string) $r->body(), 'en-ZA'));
        $this->fresh()->post($listen, $audio() + ['locale' => 'xh'], $this->bearer($learner) + ['Accept' => 'application/json'])->assertUnprocessable(); // no Xhosa recognition
        $this->assertSame(0, DB::table('speech_clips')->count());

        // Staff without learning access can't use it.
        [, $admin] = $this->fresh()->person($this->ubuntu, 'tp_admin');
        $this->fresh()->post($listen, $audio() + ['locale' => 'en'], $this->bearer($admin) + ['Accept' => 'application/json'])->assertForbidden();
    }
}
