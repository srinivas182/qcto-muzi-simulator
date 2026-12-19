<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Documents\AcceptanceLetter;
use App\Documents\Letterhead;
use App\Models\Enrolment;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/** SF-3b: after learners are placed in a class, issue and send each one's acceptance letter (unless switched off). */
final class SendAcceptanceLetters implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    /** @param list<string> $enrolmentIds */
    public function __construct(public readonly string $tenantId, public readonly array $enrolmentIds, public readonly ?string $actorId = null) {}

    public function handle(TenantContext $context, AcceptanceLetter $letters): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant === null || ! Letterhead::settings($tenant)['acceptance_auto']) {
            return;
        }
        $context->runAs($tenant, function () use ($tenant, $letters): void {
            $actor = $this->actorId !== null ? User::query()->find($this->actorId) : null;
            foreach (Enrolment::query()->whereIn('id', $this->enrolmentIds)->get() as $e) {
                if (AcceptanceLetter::current($e) !== null) {
                    continue;
                }
                try {
                    $letters->issue($tenant, $e, $actor);
                } catch (\Throwable $ex) {
                    Log::warning('Acceptance letter not issued.', ['enrolment' => $e->id, 'error' => $ex->getMessage()]);
                }
            }
        });
    }
}
