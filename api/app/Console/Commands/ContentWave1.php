<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Content\ContentWave;
use Illuminate\Console\Command;

final class ContentWave1 extends Command
{
    protected $signature = 'content:wave1 {programme? : Only this programme (code), e.g. technical-support}';

    /** @var list<string> */
    protected $aliases = ['content:load'];

    protected $description = 'Load the content waves (MCS drafts, waiting for SME review): lessons, simulators and question banks';

    public function handle(ContentWave $wave): int
    {
        foreach ($wave->load($this->argument('programme') ? (string) $this->argument('programme') : null) as $code => $c) {
            $this->info(sprintf('%s: %d lessons, %d simulators, %d question banks (drafts) added; %d already there', $code, $c['lessons'], $c['scenarios'], $c['tests'], $c['skipped'])
                .($c['refreshed'] > 0 ? sprintf('; %d coding jobs refreshed from their proven files', $c['refreshed']) : ''));
        }
        $this->line('Nothing is marked as reviewed: the subject expert signs each item off in HQ Studio.');

        return self::SUCCESS;
    }
}
