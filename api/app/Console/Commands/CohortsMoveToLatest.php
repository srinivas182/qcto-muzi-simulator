<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Programme;
use App\Programmes\CohortUpgrade;
use Illuminate\Console\Command;

/**
 * 13 Dec 2026: every class follows the newest published version of its programme, keeping what its learners did
 * (CohortUpgrade). Runs by itself on publish and on every deploy; this command is only a repair tool.
 */
final class CohortsMoveToLatest extends Command
{
    protected $signature = 'cohorts:move-to-latest {programme? : The programme code, e.g. technical-support; every programme when left out}';

    protected $description = 'Move every class to the newest published version of its programme, keeping learners\' records';

    public function handle(CohortUpgrade $upgrade): int
    {
        $code = $this->argument('programme');
        $programmes = Programme::query()->when(is_string($code), fn ($q) => $q->where('code', $code))->orderBy('code')->get();
        if ($programmes->isEmpty()) {
            $this->error('No programme with that code.');

            return self::FAILURE;
        }
        foreach ($programmes as $programme) {
            $r = $upgrade->toLatest($programme);
            if ($r['moved'] !== []) {
                $this->info("{$programme->code}: moved ".count($r['moved'])." classes ({$r['learners']} learners) to the newest version, with their progress: ".implode(', ', $r['moved']).'.');
            } elseif (is_string($code)) {
                $this->info('Every class is already on the newest version.');
            }
        }

        return self::SUCCESS;
    }
}
