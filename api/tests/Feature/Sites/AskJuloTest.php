<?php

declare(strict_types=1);

namespace Tests\Feature\Sites;

use App\Models\WebsiteQuestion;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Access\AccessTestCase;

/** LP-2: "Ask Julo" answers from the website's own words only, keeps nothing about the visitor, and HQ sees the questions. */
final class AskJuloTest extends AccessTestCase
{
    private const SITE = 'http://simuwork.test';

    /** @return array<string, string> */
    private function form(string $q): array
    {
        return ['question' => $q, 't' => Crypt::encryptString((string) (time() - 10))];
    }

    public function test_lp2_julo_answers_only_from_the_website_with_links_and_keeps_only_the_question_and_answer(): void
    {
        Cache::flush();
        config(['services.anthropic.key' => 'test-key']);
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => json_encode(['answer' => 'Learners check in on their own phone, and lateness is flagged.', 'answered' => true, 'sources' => [1]])]], 'usage' => ['input_tokens' => 900, 'output_tokens' => 60]])]);

        $page = (string) $this->fresh()->get(self::SITE.'/')->assertOk()->getContent();
        $this->assertStringContainsString('<a class="askb" href="/ask">', $page); // on every page
        $this->fresh()->get(self::SITE.'/ask')->assertOk()->assertSee('Ask a question about the platform.')->assertSee('Please don’t include personal details', false);

        $r = $this->fresh()->post(self::SITE.'/ask', $this->form('How does attendance work for learners?'))->assertOk()
            ->assertSee('Learners check in on their own phone, and lateness is flagged.')->assertSee('You asked: How does attendance work for learners?');
        $this->assertStringContainsString('no-store', (string) $r->headers->get('Cache-Control'));
        if (is_string(getenv('WT_DUMP')) && getenv('WT_DUMP') !== '') {
            file_put_contents(getenv('WT_DUMP').'/lp-ask.html', (string) $r->getContent());
        }
        $this->assertMatchesRegularExpression('#<li><a href="/[a-z-]*">#', (string) $r->getContent()); // a link to the page it came from

        // Only website passages and the question went to the AI: no sample figures from the product screens.
        Http::assertSent(function (HttpRequest $req): bool {
            $prompt = (string) data_get($req->data(), 'messages.0.content');
            $system = (string) data_get($req->data(), 'system');

            return str_contains($system, 'ONLY the numbered website passages') && str_contains($prompt, "Visitor's question: How does attendance work for learners?")
                && str_contains($prompt, 'attendance') && ! str_contains($prompt, '312') && ! str_contains($prompt, 'Sample');
        });
        $this->assertSame(1, WebsiteQuestion::query()->count());
        $this->assertSame(['question', 'answer', 'answered'], array_values(array_intersect(array_keys(WebsiteQuestion::query()->first()->getAttributes()), ['question', 'answer', 'answered', 'ip', 'name'])));
    }

    public function test_lp2_personal_details_are_never_sent_or_kept_and_bots_and_the_daily_cap_are_stopped(): void
    {
        Cache::flush();
        config(['services.anthropic.key' => 'test-key']);
        Http::fake();
        foreach (['My ID is 9001015009087, can I apply?', 'Email me at lerato@example.com please', 'Call me on 082 123 4567'] as $q) {
            $this->fresh()->post(self::SITE.'/ask', $this->form($q))->assertOk()->assertSee('Please leave out personal details')->assertDontSee('9001015009087');
        }
        $this->fresh()->post(self::SITE.'/ask', ['question' => 'How much is it?', 't' => 'forged'])->assertOk()->assertSee('Please ask your question again.');
        $this->fresh()->post(self::SITE.'/ask', $this->form('How much is it?') + ['website' => 'spam.example'])->assertOk()->assertSee('Please ask your question again.');
        Http::assertNothingSent();
        $this->assertSame(0, WebsiteQuestion::query()->count());
        Cache::put('platform.ask.'.now()->format('Y-m-d'), 10_000, now()->endOfDay());
        $this->fresh()->post(self::SITE.'/ask', $this->form('Is the website included?'))->assertOk()->assertSee('answered all the questions it can today');
        Http::assertNothingSent();
    }

    public function test_lp2_without_an_ai_key_julo_says_so_and_a_question_the_site_cannot_answer_is_marked_for_hq(): void
    {
        Cache::flush();
        config(['services.anthropic.key' => '']);
        Http::fake();
        $this->fresh()->get(self::SITE.'/ask')->assertOk()->assertSee('Julo is not available right now.');
        // Nothing on the site matches: answered without the AI, and marked for HQ.
        config(['services.anthropic.key' => 'test-key']);
        $this->fresh()->post(self::SITE.'/ask', $this->form('zzqx wobblefrump'))->assertOk()->assertSee('I can’t find that on our website.', false);
        Http::assertNothingSent();
        $this->assertFalse(WebsiteQuestion::query()->firstOrFail()->answered);
        // Only on the platform's own domain.
        $this->fresh()->get('http://admin.simuwork.test/ask')->assertNotFound();

        // HQ sees the questions; an academy admin does not.
        [, $super] = $this->person(null, 'super_admin', ['email' => 'srini@hq.test']);
        $this->fresh()->getJson($this->url('/platform/website-questions?show=unanswered', self::HQ), $this->bearer($super))->assertOk()
            ->assertJsonPath('data.0.question', 'zzqx wobblefrump')->assertJsonPath('data.0.answered', false)->assertJsonPath('meta.unanswered_30_days', 1);
    }
}
