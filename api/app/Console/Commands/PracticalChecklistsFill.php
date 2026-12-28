<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Assessment\PracticalChecklists;
use App\Models\ProgrammeVersion;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

/**
 * PE-2a: lists, for every published programme, which practical modules have an observation checklist and which would
 * get one from the curriculum; with --apply it adds only the missing ones. Runs on every update (deploy.sh).
 */
final class PracticalChecklistsFill extends Command
{
    protected $signature = 'practical:checklists {--programme=* : programme codes (default: all published)} {--apply : add the missing checklists and retire those of fundamentals}';

    protected $description = 'Check and fill in the observation checklist of every practical module from the curriculum';

    public function handle(PracticalChecklists $checklists, TenantContext $context): int
    {
        $codes = (array) $this->option('programme');
        $versions = $context->runAs(null, fn () => ProgrammeVersion::query()->with('programme')->where('status', ProgrammeVersion::PUBLISHED)
            ->when($codes !== [], fn ($q) => $q->whereHas('programme', fn ($p) => $p->whereIn('code', $codes)))->get(), platform: true);
        $added = 0;
        $retired = 0;
        foreach ($versions as $v) {
            $rows = $checklists->autoFill($v, null, ! $this->option('apply'));
            $this->line("{$v->programme->title} (v{$v->number})");
            foreach ($rows as $r) {
                $this->line("  - {$r['module']}: {$r['status']}".($r['items'] > 0 ? " ({$r['items']} items)" : ''));
                $added += $r['status'] === 'added' ? 1 : 0;
                $retired += str_starts_with($r['status'], 'retired') ? 1 : 0;
            }
        }
        $this->info($this->option('apply') ? "{$added} checklists added, {$retired} retired." : 'Dry run: nothing changed. Add --apply to add them.');

        return self::SUCCESS;
    }
}
