<?php

declare(strict_types=1);

namespace App\Sites;

use App\Ai\AiUsage;
use App\Ai\Claude;
use App\Models\WebsiteQuestion;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * LP-2: "Ask Julo" on the platform website. A visitor's question is answered only from the website's own words: the
 * server picks the passages of the site that match the question, and the AI may use nothing else. Questions with
 * personal details are never sent or kept; nothing about the visitor is stored.
 */
final class WebsiteAssistant
{
    public const MAX_LENGTH = 300;

    /** Questions the whole site answers in a day (a cost and abuse guard). */
    public const DAILY_CAP = 300;

    /** The pages Julo reads, by path. */
    private const SOURCES = ['/' => ['platform.home', 'Home'], '/training-providers' => ['platform.providers', 'For Training Providers'],
        '/quality-bodies' => ['platform.quality', 'For Quality Bodies'], '/learners' => ['platform.learners', 'For Learners'], '/pricing' => ['platform.pricing', 'Pricing']];

    private const STOP = ['the', 'and', 'for', 'are', 'you', 'your', 'can', 'does', 'how', 'what', 'with', 'this', 'that', 'have', 'from', 'will', 'who', 'our', 'any', 'there', 'about', 'which', 'when', 'into', 'its', 'they', 'them', 'use', 'get', 'not', 'all', 'one', 'out', 'has', 'was', 'but', 'why', 'where', 'need', 'want', 'would', 'should', 'could'];

    public function __construct(private readonly Claude $claude, private readonly AiUsage $usage, private readonly PlatformLanding $landing) {}

    /** HQ has an AI key and the month's AI budget is not used up. */
    public function available(): bool
    {
        if (! $this->claude->configured()) {
            return false;
        }
        $left = $this->usage->month()['left'];

        return $left === null || $left > 0;
    }

    /** A question that carries an ID number, an email address or a phone number. */
    public static function personal(string $q): bool
    {
        return preg_match('/\b\d{13}\b|[^\s@]+@[^\s@]+\.[a-z]{2,}|(\+?27|0)[\s-]?\d{2}[\s-]?\d{3}[\s-]?\d{4}\b/i', $q) === 1;
    }

    /**
     * The website in passages: each section of each page, and each guide section.
     *
     * @return list<array{path: string, title: string, text: string}>
     */
    public function passages(): array
    {
        /** @var list<array{path: string, title: string, text: string}> */
        return Cache::remember('platform.site.passages.v2', 3600, function (): array {
            // The pricing page without a visitor's quote (prices are said in words on the page).
            $data = $this->landing->data() + ['priced' => [], 'published' => false, 'calc' => null, 'result' => null];
            $out = [];
            foreach (self::SOURCES as $path => [$view, $title]) {
                $html = view($view, $data)->render();
                foreach (self::sections($html) as $chunk) {
                    $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $chunk)), ENT_QUOTES)) ?? '');
                    if (mb_strlen($text) >= 40) {
                        $out[] = ['path' => $path, 'title' => $title, 'text' => mb_substr($text, 0, 1500)];
                    }
                }
            }
            foreach (PlatformGuides::GUIDES as $slug => $g) {
                foreach ($g['sections'] as $s) {
                    $body = isset($s['p']) ? $s['p'] : implode(' ', $s['list']);
                    $out[] = ['path' => '/guides/'.$slug, 'title' => $g['title'], 'text' => $s['h'].': '.$body];
                }
            }

            return $out;
        });
    }

    /**
     * The passages that best match the question (word overlap).
     *
     * @return list<array{path: string, title: string, text: string}>
     */
    public function pick(string $question, int $n = 6): array
    {
        $words = array_values(array_diff(array_unique(self::words($question)), self::STOP));
        if ($words === []) {
            return [];
        }
        $scored = [];
        foreach ($this->passages() as $i => $p) {
            $text = mb_strtolower($p['text'].' '.$p['title']);
            $score = 0;
            foreach ($words as $w) {
                $score += min(3, substr_count($text, $w));
            }
            if ($score > 0) {
                $scored[] = [$score, $i, $p];
            }
        }
        usort($scored, fn ($a, $b) => [$b[0], $a[1]] <=> [$a[0], $b[1]]);

        return array_map(fn ($s) => $s[2], array_slice($scored, 0, $n));
    }

    /**
     * Answer a question from the website's passages. Returns null when Julo is not available.
     *
     * @return array{answer: string, answered: bool, links: list<array{path: string, title: string}>}|null
     */
    public function answer(string $question): ?array
    {
        $question = trim(preg_replace('/\s+/u', ' ', $question) ?? '');
        $passages = $this->pick($question);
        $none = ['answer' => 'I can’t find that on our website. Book a demo below and our team will answer it with you.', 'answered' => false, 'links' => []];
        if ($passages === []) {
            $this->keep($question, $none);

            return $none;
        }
        if (! $this->available()) {
            return null;
        }
        $numbered = implode("\n\n", array_map(fn ($p, $i) => '['.($i + 1)."] ({$p['title']}) {$p['text']}", $passages, array_keys($passages)));
        try {
            $r = $this->claude->json(
                'You are Julo, the assistant on the website of a South African platform for QCTO occupational training providers. '
                .'Answer the visitor using ONLY the numbered website passages provided. Do not add facts, prices, figures, dates or promises that are not in them. '
                .'If the passages do not answer the question, say so plainly and suggest booking a demo. Plain English, friendly, at most 90 words, no lists, no markdown. '
                .'Reply as JSON: {"answer": string, "answered": boolean (false if the passages did not answer it), "sources": [passage numbers you used]}.',
                "Website passages:\n{$numbered}\n\nVisitor's question: {$question}",
                600,
            );
        } catch (Throwable) {
            return null;
        }
        $answer = trim((string) ($r['answer'] ?? ''));
        if ($answer === '') {
            return null;
        }
        $links = [];
        foreach ((array) ($r['sources'] ?? []) as $n) {
            $p = $passages[(int) $n - 1] ?? null;
            if ($p !== null && ! isset($links[$p['path']])) {
                $links[$p['path']] = ['path' => $p['path'], 'title' => $p['title']];
            }
        }
        $out = ['answer' => mb_substr(strip_tags($answer), 0, 900), 'answered' => (bool) ($r['answered'] ?? true), 'links' => array_values($links)];
        $this->keep($question, $out);

        return $out;
    }

    /** Within today's cap for the whole site (counts this question). */
    public static function underCap(): bool
    {
        $key = 'platform.ask.'.now()->format('Y-m-d');
        Cache::add($key, 0, now()->endOfDay());

        return (int) Cache::increment($key) <= self::DAILY_CAP;
    }

    /** @param array{answer: string, answered: bool} $a */
    private function keep(string $question, array $a): void
    {
        WebsiteQuestion::query()->create(['question' => mb_substr($question, 0, self::MAX_LENGTH), 'answer' => $a['answer'], 'answered' => $a['answered']]);
    }

    /**
     * The HTML of each section of a page's main content, without its sample screens and charts: those show sample
     * figures, which are not facts Julo may repeat.
     *
     * @return list<string>
     */
    private static function sections(string $html): array
    {
        $doc = new \DOMDocument;
        @$doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xp = new \DOMXPath($doc);
        $drop = $xp->query('//style|//script|//form|//svg|//*[contains(concat(" ", normalize-space(@class), " "), " win ")]|//*[contains(concat(" ", normalize-space(@class), " "), " sample ")]|//*[contains(concat(" ", normalize-space(@class), " "), " note ")]|//*[contains(concat(" ", normalize-space(@class), " "), " chart ")]|//*[contains(concat(" ", normalize-space(@class), " "), " ph2 ")]|//*[contains(concat(" ", normalize-space(@class), " "), " tl2 ")]');
        foreach ($drop === false ? [] : iterator_to_array($drop) as $node) {
            $node->parentNode?->removeChild($node);
        }
        $out = [];
        $sections = $xp->query('//main//section');
        foreach ($sections === false ? [] : $sections as $sec) {
            $out[] = (string) $doc->saveHTML($sec);
        }

        return $out;
    }

    /** @return list<string> */
    private static function words(string $s): array
    {
        preg_match_all('/[\p{L}\p{N}]{3,}/u', mb_strtolower($s), $m);

        return $m[0];
    }
}
