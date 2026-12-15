<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Video\SlideClips;
use App\Video\SlidePictures;
use App\Video\SlideRenderer;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Access\AccessTestCase;

/** V-3: pictures for classroom-video slides (stock first, AI when stock has none) and moving slides. */
final class SlidePicturesTest extends AccessTestCase
{
    private function jpeg(): string
    {
        $im = imagecreatetruecolor(800, 500);
        imagefilledrectangle($im, 0, 0, 800, 500, (int) imagecolorallocate($im, 40, 120, 160));
        ob_start();
        imagejpeg($im, null, 90);

        return (string) ob_get_clean().str_repeat(' ', 2500);
    }

    public function test_hq_saves_the_picture_keys_write_only(): void
    {
        [, $hq] = $this->person(null, 'super_admin', ['email' => 'zanele@hq.test']);
        $put = fn (array $b) => $this->fresh()->putJson($this->url('/platform/settings/pictures', self::HQ), $b, $this->bearer($hq));
        $put(['pexels_key' => 'pexels_key_0123456789ABCD'])->assertOk()->assertJsonPath('data.pexels', 'ABCD')->assertJsonPath('data.configured', true)->assertJsonMissingPath('data.pexels_key');
        $put(['pixabay_key' => '12345678-0123456789abcdef0123'])->assertOk()->assertJsonPath('data.pixabay', '0123');
        $put(['openai_key' => 'bad key!'])->assertUnprocessable();
        $this->assertAudited('platform.setting_saved', ['meta->setting' => SlidePictures::SETTING_PEXELS]);
    }

    public function test_a_stock_photo_first_and_an_ai_picture_only_when_stock_has_none(): void
    {
        config(['services.pexels.key' => 'pexels-test', 'services.openai_images.key' => 'sk-test']);
        $jpeg = $this->jpeg();
        Http::fake([
            'api.pexels.com/v1/search?query=antistatic*' => Http::response(['photos' => [['photographer' => 'Thabo M', 'src' => ['large' => 'https://images.pexels.test/1.jpg']]]]),
            'api.pexels.com/*' => Http::response(['photos' => []]),
            'images.pexels.test/*' => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg']),
            'api.openai.com/v1/images/generations' => Http::response(['data' => [['b64_json' => base64_encode($jpeg)]]]),
        ]);
        $p = app(SlidePictures::class);
        $stock = $p->find('antistatic wrist strap technician', 'Technical Support');
        $this->assertSame(['Photo: Thabo M / Pexels', false], [$stock['credit'] ?? null, $stock['ai'] ?? null]);
        $drawn = $p->find('township spaza shop counter', 'Technopreneur');
        $this->assertSame(['Picture made with AI', true], [$drawn['credit'] ?? null, $drawn['ai'] ?? null]);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'openai.com') && str_contains((string) $r['prompt'], 'township spaza shop counter') && str_contains((string) $r['prompt'], 'no logos'));
        // Moving slide: points appear one by one over the spoken length; the picture is in the clip.
        $scene = ['kind' => 'slide', 'layout' => 'steps', 'title' => 'Safe steps', 'points' => ['Shut down', 'Unplug', 'Drain'], 'details' => [], 'say' => str_repeat('word ', 46)];
        $this->assertSame([0.0, 1.26, 6.86, 12.46], SlideClips::reveals($scene, 21.0));
        if (SlideClips::available()) {
            $clip = app(SlideClips::class)->make($scene, 'Julo Code Simulators', 2, 9, false, $stock['file'] ?? null, $stock['credit'] ?? null);
            $this->assertNotNull($clip);
            $this->assertGreaterThan(1000, filesize((string) $clip));
        }
        // V-3c: Pixabay comes first when it has a key.
        config(['services.pixabay.key' => 'pixabay-test']);
        Http::fake(['pixabay.com/api/*' => Http::response(['hits' => [['user' => 'Lindiwe', 'largeImageURL' => 'https://cdn.pixabay.test/2.jpg']]]), 'cdn.pixabay.test/*' => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg'])]);
        $this->assertSame('Image: Lindiwe / Pixabay', app(SlidePictures::class)->find('RAM module motherboard', 'Technical Support')['credit'] ?? null);
        $this->assertNotSame('', app(SlideRenderer::class)->render($scene, 'x', 1, 1, false, ['picture' => $stock['file'] ?? null, 'shown' => 1]));
    }
}
