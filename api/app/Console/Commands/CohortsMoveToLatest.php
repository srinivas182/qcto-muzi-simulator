<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Programme;
use App\Programmes\CohortUpgrade;
use Illuminate\Console\Command;

/** 13 Dec 2026: move classes that have not started learning to the newest published version of their programme. */
final class CohortsMoveToLatest extends Command
{
    protected $signature = 'cohorts:move-to-latest {programme : The programme code, e.g. technical-support}';

    protected $description = 'Move classes that have not started learning to the newest published version of a programme';

    public function handle(CohortUpgrade $upgrade): int
    {
        $programme = Programme::query()->where('code', (string) $this->argument('programme'))->first();
        if ($programme === null) {
            $this->error('No programme with that code.');

            return self::FAILURE;
        }
        $r = $upgrade->toLatest($programme);
        $this->info($r['moved'] === [] ? 'No class needed moving.' : 'Moved '.count($r['moved'])." classes ({$r['learners']} learners) to the newest version: ".implode(', ', $r['moved']).'.');
        if ($r['kept'] !== []) {
            $this->line('Kept on their version (learning already started): '.implode(', ', $r['kept']).'.');
        }

        return self::SUCCESS;
    }
}
