<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Identity\TwoStepAdmin;
use App\Identity\TwoStepPolicy;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\TwoStepReminder;
use App\Tenancy\DomainService;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/** SEC-1d: once a day during the grace period, remind academy staff who have not set up two-step sign-in. */
final class TwoStepRemind extends Command
{
    protected $signature = 'two-step:remind';

    protected $description = 'Remind staff to set up two-step sign-in during the grace period (SEC-1d)';

    public function handle(TwoStepPolicy $policy, TwoStepAdmin $admin, TenantContext $context): int
    {
        if (! $policy->isRequired()) {
            $this->info('Two-step sign-in is not required yet.');

            return self::SUCCESS;
        }
        $sent = 0;
        foreach (Tenant::query()->where('status', '!=', Tenant::STATUS_ARCHIVED)->get() as $tenant) {
            $sent += (int) $context->runAs($tenant, function () use ($tenant, $policy, $admin): int {
                $n = 0;
                $set = $admin->setUp($admin->staff())->select('users.id');
                foreach ($admin->staff()->whereNotNull('email')->whereNotIn('users.id', $set)->get() as $user) {
                    /** @var User $user */
                    $deadline = $policy->deadline($user);
                    if ($deadline === null || $deadline->isPast()) {
                        continue;
                    }
                    try {
                        $user->notify(new TwoStepReminder($deadline->timezone('Africa/Johannesburg')->format('j M Y'), 'https://'.DomainService::primaryHost($tenant).'/account'));
                        $n++;
                    } catch (Throwable $e) {
                        Log::warning('Two-step reminder not sent', ['user' => $user->id, 'error' => $e->getMessage()]);
                    }
                }

                return $n;
            });
        }
        $this->info("Reminders sent: {$sent}");

        return self::SUCCESS;
    }
}
