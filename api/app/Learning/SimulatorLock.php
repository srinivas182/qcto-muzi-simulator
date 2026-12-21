<?php

declare(strict_types=1);

namespace App\Learning;

use App\Models\User;
use App\Platform\PlatformSettings;
use Illuminate\Validation\ValidationException;

/**
 * SC-1 (Srini, 21 Dec 2026: "we use simulators as developed"): on a live site simulators are locked, so they run
 * exactly as MCS built and tested them and every update brings them up to their files. HQ can still open, test and
 * review them; changing one needs HQ to unlock editing on purpose (HQ → Simulator health), which is audited.
 */
final class SimulatorLock
{
    public const KEY = 'simulator_editing';

    public function __construct(private readonly PlatformSettings $settings) {}

    public function locked(): bool
    {
        $set = $this->settings->get(self::KEY);

        return $set === null ? ! (bool) config('content.simulator_editing') : $set !== 'on';
    }

    public function assertOpen(): void
    {
        if ($this->locked()) {
            throw ValidationException::withMessages(['locked' => 'Simulators are locked: they run exactly as MCS built and tested them. To change one, HQ unlocks editing in HQ → Simulator health.']);
        }
    }

    public function set(bool $editing, User $actor): void
    {
        $this->settings->put(self::KEY, $editing ? 'on' : 'off', $actor);
    }
}
