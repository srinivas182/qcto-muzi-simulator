<?php

declare(strict_types=1);

namespace App\Platform;

use App\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HQ platform settings (Sprint 6.5a), such as the AI provider key. Values are stored encrypted and secrets are
 * never sent back to the browser: the settings page only shows their last four characters.
 */
final class PlatformSettings
{
    /** @var array<string, string|null> */
    private array $memo = [];

    public function __construct(private readonly AuditLogger $audit) {}

    public function get(string $key): ?string
    {
        if (array_key_exists($key, $this->memo)) {
            return $this->memo[$key];
        }
        $value = null;
        // No database yet (an artisan command at build time): treat as not set.
        $raw = rescue(fn () => Schema::hasTable('platform_settings') ? DB::table('platform_settings')->where('key', $key)->value('value') : null, null, report: false);
        if ($raw !== null) {
            try {
                $value = is_string($raw) ? Crypt::decryptString($raw) : null;
            } catch (DecryptException) {
                $value = null; // the app key changed: treat as not set, so HQ can enter it again
            }
        }

        return $this->memo[$key] = $value;
    }

    /** Forget what was read, so the next read sees the database (settings saved by another request). */
    public function forget(): void
    {
        $this->memo = [];
    }

    /** Save (or with null, remove) a setting. Only the setting's name is audited, never its value. */
    public function put(string $key, ?string $value, User $actor): void
    {
        if ($value === null || $value === '') {
            DB::table('platform_settings')->where('key', $key)->delete();
            $this->audit->record('platform.setting_removed', null, null, ['setting' => $key], $actor);
        } else {
            DB::table('platform_settings')->updateOrInsert(['key' => $key], ['value' => Crypt::encryptString($value), 'updated_by' => $actor->name, 'updated_at' => now(), 'created_at' => now()]);
            $this->audit->record('platform.setting_saved', null, null, ['setting' => $key], $actor);
        }
        unset($this->memo[$key]);
    }

    /** @return array{by: string|null, at: string|null}|null */
    public function meta(string $key): ?array
    {
        $row = Schema::hasTable('platform_settings') ? DB::table('platform_settings')->where('key', $key)->first(['updated_by', 'updated_at']) : null;

        return $row === null ? null : ['by' => $row->updated_by, 'at' => $row->updated_at ? (string) $row->updated_at : null];
    }
}
