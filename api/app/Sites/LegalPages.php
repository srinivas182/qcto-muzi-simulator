<?php

declare(strict_types=1);

namespace App\Sites;

use App\Audit\AuditLogger;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * OB-5b (Srini, 20 Dec 2026): every academy has a Terms of Use page (/terms) and a POPIA notice (/privacy). The default
 * text is filled with the academy's own name, address and contacts; the academy may replace it with its own text.
 * Each change raises the version, so learners and staff are asked to agree again at their next sign-in.
 */
final class LegalPages
{
    public const DOCS = ['terms', 'privacy'];

    /** Which consent purpose each page backs. */
    public const PURPOSE = ['terms' => 'terms', 'privacy' => 'popia_processing'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{body: string, custom: bool, version: int, updated_at: string|null, officer: string|null} */
    public function get(?Tenant $tenant, string $doc): array
    {
        $saved = $tenant?->settings['legal'][$doc] ?? null;
        $custom = is_array($saved) && is_string($saved['body'] ?? null) && trim($saved['body']) !== '';

        return [
            'body' => $custom ? (string) $saved['body'] : $this->default($tenant, $doc),
            'custom' => $custom,
            'version' => (int) ($saved['version'] ?? 0),
            'updated_at' => is_array($saved) ? ($saved['updated_at'] ?? null) : null,
            'officer' => self::officer($tenant),
        ];
    }

    /** The page's text as safe HTML (markdown, with any HTML the author typed stripped). */
    public function html(?Tenant $tenant, string $doc): string
    {
        return Str::markdown($this->get($tenant, $doc)['body'], ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    /** Save the academy's own text, or null to go back to the default. Either way the version goes up. */
    public function save(Tenant $tenant, string $doc, ?string $body, ?string $officer, User $actor): void
    {
        if (! in_array($doc, self::DOCS, true)) {
            throw ValidationException::withMessages(['doc' => 'Choose the terms or the POPIA notice.']);
        }
        $body = $body !== null && trim($body) !== '' ? trim($body) : null;
        $settings = $tenant->settings;
        $before = (int) ($settings['legal'][$doc]['version'] ?? 0);
        $settings['legal'][$doc] = ['body' => $body, 'version' => $before + 1, 'updated_at' => now()->toIso8601String()];
        if ($officer !== null) {
            $settings['legal']['officer'] = trim($officer) !== '' ? trim($officer) : null;
        }
        $tenant->forceFill(['settings' => $settings])->save();
        $this->audit->record($body === null ? 'legal.reset' : 'legal.updated', $tenant, null, ['doc' => $doc, 'version' => $before + 1], $actor);
    }

    /** The consent version for a purpose at this academy: the platform's version, plus the academy's edits. */
    public static function consentVersion(?Tenant $tenant, string $purpose, string $base): string
    {
        $doc = array_search($purpose, self::PURPOSE, true);
        $n = $doc !== false && $tenant !== null ? (int) ($tenant->settings['legal'][$doc]['version'] ?? 0) : 0;

        return $n > 0 ? "{$base}.a{$n}" : $base;
    }

    private static function officer(?Tenant $tenant): ?string
    {
        $o = $tenant?->settings['legal']['officer'] ?? null;

        return is_string($o) && $o !== '' ? $o : null;
    }

    /** " (Legal Name (Pty) Ltd, registration number …)", or nothing when there is nothing more to say. */
    private static function company(string $name, ?string $legal, ?string $reg): string
    {
        $parts = array_filter([$legal !== null && $legal !== '' && $legal !== $name ? $legal : null, $reg !== null && $reg !== '' ? "registration number {$reg}" : null]);

        return $parts === [] ? '' : ' ('.implode(', ', $parts).')';
    }

    private function default(?Tenant $tenant, string $doc): string
    {
        $text = (string) file_get_contents(resource_path("legal/{$doc}.md"));
        $a = $tenant->address ?? [];
        $address = implode(', ', array_filter([$a['line1'] ?? null, $a['line2'] ?? null, $a['city'] ?? null, $a['province'] ?? null, $a['postal_code'] ?? null]));
        $name = $tenant->name ?? (string) config('app.name');
        $email = $tenant->contact_email ?? (string) config('mail.from.address');
        $fill = [
            '{academy}' => $name,
            '{company}' => self::company($name, $tenant->legal_name ?? null, $tenant->registration_number ?? null),
            '{address}' => $address !== '' ? $address : 'see our website',
            '{email}' => $email,
            '{phone}' => $tenant->contact_phone ?? 'see our website',
            '{officer}' => self::officer($tenant) ?? "the head of the academy, at {$email}",
        ];

        return strtr($text, $fill);
    }
}
