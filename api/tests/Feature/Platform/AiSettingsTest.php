<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Ai\Claude;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Access\AccessTestCase;

/** Sprint 6.5a: HQ keeps the AI provider key in Settings: encrypted, write-only, audited. */
final class AiSettingsTest extends AccessTestCase
{
    public function test_hq_saves_the_ai_key_in_settings_encrypted_and_never_shown_again(): void
    {
        config(['services.anthropic.key' => '', 'services.anthropic.model' => 'claude-env-model']);
        [, $admin] = $this->person(null, 'super_admin');
        [, $designer] = $this->person(null, 'scenario_designer');
        $url = $this->url('/platform/settings/ai', self::HQ);
        $key = 'sk-ant-api03-'.str_repeat('a1B2', 10).'XyZ9';

        $this->fresh()->getJson($url, $this->bearer($admin))->assertOk()->assertJson(['data' => ['configured' => false, 'source' => null, 'last4' => null, 'model' => 'claude-env-model']]);
        $this->fresh()->putJson($url, ['key' => $key], $this->bearer($designer))->assertForbidden(); // only staff who manage settings
        $this->fresh()->putJson($url, ['key' => 'short'], $this->bearer($admin))->assertUnprocessable();

        $saved = $this->fresh()->putJson($url, ['key' => $key, 'model' => 'claude-chosen'], $this->bearer($admin))->assertOk()->json('data');
        $this->assertSame([true, 'settings', 'XyZ9', 'claude-chosen'], [$saved['configured'], $saved['source'], $saved['last4'], $saved['model']]);
        $this->assertStringNotContainsString($key, (string) json_encode($saved)); // the key never comes back
        $stored = (string) DB::table('platform_settings')->where('key', Claude::SETTING_KEY)->value('value');
        $this->assertStringNotContainsString('a1B2', $stored); // encrypted at rest
        $audit = app(TenantContext::class)->runAs(null, fn () => DB::table('audit_logs')->where('action', 'platform.setting_saved')->get(), platform: true);
        $this->assertCount(2, $audit);
        $this->assertStringNotContainsString($key, (string) json_encode($audit)); // only the setting's name is audited

        // Every AI feature now uses it: the studio sees AI as ready, and requests carry the saved key and model.
        Http::fake(['api.anthropic.com/*' => Http::sequence()->push(['content' => [['type' => 'text', 'text' => '{"ok":true}']]])
            ->whenEmpty(Http::response(['error' => ['message' => 'invalid x-api-key']], 401))]);
        $this->fresh()->postJson("{$url}/test", [], $this->bearer($admin))->assertOk()->assertJsonPath('data.ok', true);
        Http::assertSent(fn ($r) => $r->header('x-api-key') === [$key] && $r['model'] === 'claude-chosen');

        // Removing it falls back to the server's environment key, if there is one.
        config(['services.anthropic.key' => 'env-key-'.str_repeat('z', 20)]);
        $this->fresh()->putJson($url, ['key' => null], $this->bearer($admin))->assertOk()->assertJson(['data' => ['configured' => true, 'source' => 'env', 'last4' => 'zzzz']]);
        $this->assertSame(0, DB::table('platform_settings')->where('key', Claude::SETTING_KEY)->count());

        // A failing key is reported plainly, not as an error page.
        $this->fresh()->postJson("{$url}/test", [], $this->bearer($admin))->assertOk()->assertJsonPath('data.ok', false);
    }
}
