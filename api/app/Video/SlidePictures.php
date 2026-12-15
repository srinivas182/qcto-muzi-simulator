<?php

declare(strict_types=1);

namespace App\Video;

use App\Platform\PlatformSettings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * V-3: a real picture for each classroom-video slide. First a free stock photo, searched with the words the AI chose
 * for the slide: Pixabay (V-3c, 15 Dec 2026: Pexels stopped issuing new API keys), or Pexels for an existing key; both
 * free for commercial use, credited small on the slide. Only when stock has nothing that fits (or HQ has no stock
 * key) is a picture drawn by AI (OpenAI images, about two US cents each). Without either key the
 * slides stay plain. Only the search words or the picture description go out: no learner data.
 */
final class SlidePictures
{
    public const SETTING_PIXABAY = 'pictures.pixabay_key';

    public const SETTING_PEXELS = 'pictures.pexels_key';

    public const SETTING_OPENAI = 'pictures.openai_key';

    /** What one AI picture costs (OpenAI gpt-image-1, low quality, 1536×1024), for the estimate. */
    public const AI_PICTURE_COST = 0.02;

    public function __construct(private readonly PlatformSettings $settings) {}

    public function pixabayKey(): string
    {
        return (string) ($this->settings->get(self::SETTING_PIXABAY) ?? config('services.pixabay.key', ''));
    }

    /** Any free stock source set up (Pixabay or Pexels). */
    public function stockKey(): bool
    {
        return $this->pixabayKey() !== '' || $this->pexelsKey() !== '';
    }

    public function pexelsKey(): string
    {
        return (string) ($this->settings->get(self::SETTING_PEXELS) ?? config('services.pexels.key', ''));
    }

    public function openAiKey(): string
    {
        return (string) ($this->settings->get(self::SETTING_OPENAI) ?? config('services.openai_images.key', ''));
    }

    public function configured(): bool
    {
        return $this->stockKey() || $this->openAiKey() !== '';
    }

    /**
     * A picture for a slide, saved to a temporary file.
     *
     * @return array{file: string, credit: string|null, ai: bool}|null
     */
    public function find(string $words, string $context): ?array
    {
        $words = trim(mb_substr($words, 0, 80));
        if ($words === '') {
            return null;
        }

        return $this->pixabay($words) ?? $this->stock($words) ?? $this->drawn($words, $context);
    }

    /** @return array{file: string, credit: string|null, ai: bool}|null */
    private function pixabay(string $words): ?array
    {
        if ($this->pixabayKey() === '') {
            return null;
        }
        try {
            $r = Http::timeout(20)->get('https://pixabay.com/api/', ['key' => $this->pixabayKey(), 'q' => mb_substr($words, 0, 100), 'image_type' => 'photo',
                'orientation' => 'horizontal', 'safesearch' => 'true', 'per_page' => 5]);
            $hit = collect((array) $r->json('hits'))->first(fn ($h) => is_array($h) && is_string($h['largeImageURL'] ?? null));
            if (! $r->successful() || ! is_array($hit)) {
                return null;
            }
            $file = (string) tempnam(sys_get_temp_dir(), 'pic');
            Http::timeout(30)->sink($file)->get((string) $hit['largeImageURL']);

            return filesize($file) >= 2000 ? ['file' => $file, 'credit' => 'Image: '.mb_substr((string) ($hit['user'] ?? 'Pixabay'), 0, 40).' / Pixabay', 'ai' => false] : null;
        } catch (Throwable $e) {
            Log::info('Slide picture: Pixabay did not answer', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /** @return array{file: string, credit: string|null, ai: bool}|null */
    private function stock(string $words): ?array
    {
        if ($this->pexelsKey() === '') {
            return null;
        }
        try {
            $r = Http::withHeaders(['Authorization' => $this->pexelsKey()])->timeout(20)
                ->get('https://api.pexels.com/v1/search', ['query' => $words, 'per_page' => 5, 'orientation' => 'landscape', 'size' => 'medium']);
            $photo = collect((array) $r->json('photos'))->first(fn ($p) => is_array($p) && is_string($p['src']['large'] ?? null));
            if (! $r->successful() || ! is_array($photo)) {
                return null;
            }
            $file = (string) tempnam(sys_get_temp_dir(), 'pic');
            Http::timeout(30)->sink($file)->get((string) $photo['src']['large']);
            if (filesize($file) < 2000) {
                return null;
            }

            return ['file' => $file, 'credit' => 'Photo: '.mb_substr((string) ($photo['photographer'] ?? 'Pexels'), 0, 40).' / Pexels', 'ai' => false];
        } catch (Throwable $e) {
            Log::info('Slide picture: Pexels did not answer', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /** @return array{file: string, credit: string|null, ai: bool}|null */
    private function drawn(string $words, string $context): ?array
    {
        if ($this->openAiKey() === '') {
            return null;
        }
        try {
            $r = Http::withToken($this->openAiKey())->timeout(120)->post('https://api.openai.com/v1/images/generations', [
                'model' => 'gpt-image-1', 'size' => '1536x1024', 'quality' => 'low', 'n' => 1,
                'prompt' => "A realistic, well-lit photograph for a workplace training slide in South Africa ({$context}): {$words}. "
                    .'No text, no letters, no logos, no brand names, no recognisable real people.',
            ]);
            $b64 = $r->json('data.0.b64_json');
            if (! $r->successful() || ! is_string($b64)) {
                return null;
            }
            $file = (string) tempnam(sys_get_temp_dir(), 'pic');
            file_put_contents($file, (string) base64_decode($b64, true));

            return filesize($file) > 2000 ? ['file' => $file, 'credit' => 'Picture made with AI', 'ai' => true] : null;
        } catch (Throwable $e) {
            Log::info('Slide picture: AI picture not made', ['error' => $e->getMessage()]);

            return null;
        }
    }
}
