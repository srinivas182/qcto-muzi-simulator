<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Ai\Claude;
use App\Jobs\DraftDutyArea;
use App\Models\Programme;
use App\Models\User;
use App\Programmes\BatchDrafting;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 6.5: draft every duty area of a content batch with AI, in one go ("Draft all duty areas").
 * Only gaps are drafted; everything is an AI draft waiting in the SME review queue; nothing is published.
 */
final class ContentDraft extends Command
{
    protected $signature = 'content:draft
        {programmes?* : Programme codes (default: the batch)}
        {--batch=1 : Content batch from config content.batches}
        {--by= : Email of the HQ staff member the drafts are recorded against (default: the first super admin)}
        {--dry-run : Only list what is missing and how many AI calls it would take}
        {--queue : Queue one job per duty area instead of running here}';

    protected $description = 'Batch AI drafting: lessons, a simulator and questions for every duty area that is missing them';

    public function handle(BatchDrafting $drafting, Claude $ai, TenantContext $context): int
    {
        $codes = $this->argument('programmes') ?: (array) config('content.batches.'.(int) $this->option('batch'), []);
        $programmes = $context->runAs(null, fn () => Programme::query()->whereIn('code', $codes)->get()->sortBy(fn ($p) => array_search($p->code, $codes, true))->values(), platform: true);
        if ($programmes->isEmpty()) {
            $this->error('No programmes found. Run programmes:import --publish first.');

            return self::FAILURE;
        }
        $dry = (bool) $this->option('dry-run');
        if (! $dry && ! $ai->configured()) {
            $this->error('AI is not set up. Save the key in HQ → Settings → AI provider (or set ANTHROPIC_API_KEY).');

            return self::FAILURE;
        }
        $actor = $this->actor();
        if (! $dry && $actor === null) {
            $this->error('No HQ staff member to record the drafts against. Use --by=email.');

            return self::FAILURE;
        }

        $rows = [];
        $calls = 0;
        foreach ($programmes as $programme) {
            if ($context->runAs(null, fn () => $programme->published()->first(), platform: true) === null) {
                $this->warn("{$programme->code}: no published version, skipped.");

                continue;
            }
            $areas = $context->runAs(null, fn () => DB::table('duty_areas')->where('programme_version_id', $programme->published()->value('id'))->orderBy('number')->get(['id', 'number', 'title']), platform: true);
            foreach ($areas as $area) {
                $plan = $drafting->plan($programme, (string) $area->id);
                $scene = BatchDrafting::sceneFor($programme->code, (string) $area->title);
                $n = count($plan['lessons']) + (int) ($plan['scenario'] && $scene !== null) + (int) $plan['questions'];
                $calls += $n;
                $rows[] = [$programme->code, "{$area->number}. {$area->title}", count($plan['lessons']), $plan['scenario'] ? ($scene ?? 'no scene') : '—', $plan['questions'] ? 'yes' : '—', $n];
                if ($dry || $n === 0) {
                    continue;
                }
                if ($this->option('queue')) {
                    DraftDutyArea::dispatch($programme, (string) $area->id, $scene, $actor);
                } else {
                    $this->line("Drafting {$programme->code} · {$area->number}. {$area->title} …");
                    /** @var User $actor */
                    $state = $drafting->run($programme, (string) $area->id, $scene, $actor);
                    $this->line('  made: '.(implode(', ', $state['made']) ?: 'nothing').($state['failed'] !== [] ? ' · failed: '.implode(', ', $state['failed']) : ''));
                }
            }
        }
        $this->table(['Programme', 'Duty area', 'Lessons', 'Simulator', 'Test', 'AI calls'], $rows);
        $this->info(($dry ? 'Would make' : ($this->option('queue') ? 'Queued' : 'Made')).": {$calls} AI calls. Every draft waits in HQ → Review queue; nothing is published.");

        return self::SUCCESS;
    }

    private function actor(): ?User
    {
        $email = $this->option('by');

        return app(TenantContext::class)->runAs(null, fn () => is_string($email) && $email !== ''
            ? User::query()->whereNull('tenant_id')->where('email', $email)->first()
            : User::query()->whereNull('tenant_id')->whereHas('roles', fn ($q) => $q->where('key', 'super_admin'))->orderBy('created_at')->first(), platform: true);
    }
}
