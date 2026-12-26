<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use Tests\TestCase;

/** SEC-6: `./deploy.sh harden` asks first, never locks the person running it out, and never deletes anything. */
final class ServerHardeningTest extends TestCase
{
    private function harden(): string
    {
        $script = (string) file_get_contents(base_path('../deploy.sh'));
        $start = strpos($script, 'cmd_harden() {');
        $this->assertNotFalse($start);
        $end = strpos($script, "\n}\n", $start);

        return substr($script, $start, (int) $end - $start);
    }

    public function test_it_reports_first_asks_before_changing_and_keeps_the_current_ssh_session(): void
    {
        $h = $this->harden();
        $this->assertStringContainsString('[ "${1:-}" = "--check" ] && check=1', $h);
        $this->assertStringContainsString('read -r -p "Make these changes? [y/N] "', $h);
        $this->assertStringContainsString('${allow//,/ } $me', $h, 'the address you are connected from always keeps SSH');
        $this->assertStringContainsString('if sshd -t; then', $h, 'SSH settings are checked before they are applied');
        $this->assertStringContainsString('[ -s /root/.ssh/authorized_keys ]', $h, 'passwords stay on until a key is in place');
    }

    public function test_it_never_deletes_data_and_never_closes_the_web_to_non_cloudflare_visitors(): void
    {
        $h = $this->harden();
        $this->assertDoesNotMatchRegularExpression('/\brm -rf\b|docker (volume|system) prune|DROP /i', $h);
        // The only file it may remove is its own SSH settings file, when sshd refuses them.
        preg_match_all('/\brm -f ([^;\n]+)/', $h, $m);
        $this->assertSame(['/etc/ssh/sshd_config.d/10-simuwork-harden.conf'], array_map('trim', $m[1]));
        $this->assertStringContainsString('ufw allow 80/tcp', $h);
        $this->assertStringContainsString('ufw allow 443/tcp', $h);
    }

    /** SEC-7: the restore drill uses a throwaway database with no network and never touches the live one. */
    public function test_the_restore_drill_never_touches_the_live_database(): void
    {
        $script = (string) file_get_contents(base_path('../deploy.sh'));
        $start = (int) strpos($script, 'cmd_drill() {');
        $drill = substr($script, $start, (int) strpos($script, "\n}\n", $start) - $start);
        $this->assertStringContainsString('docker run -d --rm --name "$name" --network none', $drill);
        $this->assertStringContainsString('trap \'docker rm -f "$name"', $drill, 'only its own throwaway container is removed');
        $this->assertDoesNotMatchRegularExpression('/DROP DATABASE|compose_tag "\$tag" (stop|exec -T postgres psql -v ON_ERROR_STOP)/', $drill);
        $this->assertStringContainsString('date +%s > "$STATE/last-drill"', $drill);
    }
}
