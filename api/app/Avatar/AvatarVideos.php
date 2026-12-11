<?php

declare(strict_types=1);

namespace App\Avatar;

use App\Platform\PlatformSettings;

/**
 * Sprint A2: which service makes presenter videos. HQ picks HeyGen or Synthesia in Settings; if only one is set up,
 * that one is used. Video references carry their provider ("synthesia:<id>"), so a video started before HQ switches
 * still finishes at the service that started it.
 */
final class AvatarVideos
{
    public const PROVIDERS = ['heygen', 'synthesia'];

    public const SETTING_PROVIDER = 'avatar.provider';

    public function __construct(private readonly PlatformSettings $settings, private readonly HeyGen $heygen, private readonly Synthesia $synthesia) {}

    public function provider(): string
    {
        $chosen = (string) ($this->settings->get(self::SETTING_PROVIDER) ?? '');
        if ($chosen === 'synthesia' && $this->synthesia->configured()) {
            return 'synthesia';
        }
        if ($chosen === 'heygen' && $this->heygen->configured()) {
            return 'heygen';
        }

        return $this->heygen->configured() || ! $this->synthesia->configured() ? 'heygen' : 'synthesia';
    }

    public function configured(): bool
    {
        return $this->heygen->configured() || $this->synthesia->configured();
    }

    /** Starts a video at the chosen service; returns a reference that remembers which one. */
    public function start(string $script, string $presenter): string
    {
        return $this->provider() === 'synthesia' ? 'synthesia:'.$this->synthesia->start($script, $presenter) : $this->heygen->start($script, $presenter);
    }

    /** @return array{status: string, url: string|null} */
    public function status(string $ref): array
    {
        return str_starts_with($ref, 'synthesia:') ? $this->synthesia->status(substr($ref, 10)) : $this->heygen->status($ref);
    }
}
