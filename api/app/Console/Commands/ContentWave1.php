<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Content\ContentWave;
use App\Models\Programme;
use App\Programmes\Crosswalk;
use App\Programmes\CrosswalkMaps;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

final class ContentWave1 extends Command
{
    protected $signature = 'content:wave1 {programme? : Only this programme (code), e.g. technical-support}';

    /** @var list<string> */
    protected $aliases = ['content:load'];

    protected $description = 'Load the content waves (MCS drafts, waiting for SME review): lessons, simulators and question banks';

    public function handle(ContentWave $wave, Crosswalk $crosswalk, TenantContext $context): int
    {
        foreach ($wave->load($this->argument('programme') ? (string) $this->argument('programme') : null) as $code => $c) {
            $this->info(sprintf('%s: %d lessons, %d simulators, %d question banks (drafts) added; %d already there', $code, $c['lessons'], $c['scenarios'], $c['tests'], $c['skipped'])
                .($c['refreshed'] > 0 ? sprintf('; %d simulators and lessons brought up to date with their files', $c['refreshed']) : ''));
        }
        // 16 Dec 2026: link the content to the published curriculum's unit standards from the MCS map on every deploy,
        // so a curriculum imported before the map (or content loaded after the launch) shows in its topics.
        $context->runAs(null, function () use ($crosswalk): void {
            foreach (array_keys(CrosswalkMaps::MAPS) as $code) {
                $programme = Programme::query()->where('code', $code)->first();
                if ($programme !== null && $programme->published()->exists()) {
                    $n = $crosswalk->applyBuiltIn($programme);
                    $this->info("{$code}: {$n} new links from the MCS map (awaiting an expert); content of earlier links brought up to date.");
                }
            }
        }, platform: true);
        $this->line('Nothing is marked as reviewed: the subject expert signs each item off in HQ Studio.');

        return self::SUCCESS;
    }
}
