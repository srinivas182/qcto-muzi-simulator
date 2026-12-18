<?php

declare(strict_types=1);

namespace App\Projects;

use App\Models\Project;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\ProjectDeadlineReminder;
use App\Tenancy\DomainService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * U7-2a: inside one provider: email the people who manage projects 14 and 3 days before each SETA date that is
 * not done, and before each open tranche whose evidence is not complete.
 */
final class ProjectReminders
{
    public const DAYS = [14, 3];

    public function __construct(private readonly Projects $projects, private readonly Companies $companies) {}

    public function run(Tenant $tenant): int
    {
        $sent = 0;
        $people = null;
        foreach (Project::query()->with(['centres', 'tranches'])->where('status', 'active')->get() as $project) {
            $due = [];
            foreach ($project->sla as $s) {
                if ($s['done_on'] === null && in_array((int) today()->diffInDays(Carbon::parse($s['due_on']), false), self::DAYS, true)) {
                    $due[] = "{$s['label']} is due on ".Carbon::parse($s['due_on'])->format('j F Y').'.';
                }
            }
            foreach ($this->projects->summary($project)['tranches'] as $t) {
                if ($t['status'] === 'open' && ! $t['ready'] && $t['due_on'] !== null && in_array((int) today()->diffInDays(Carbon::parse($t['due_on']), false), self::DAYS, true)) {
                    $due[] = "{$t['name']} is due on ".Carbon::parse($t['due_on'])->format('j F Y').' and its evidence is not complete yet.';
                }
            }
            if ($due === []) {
                continue;
            }
            $people ??= User::query()->where('status', User::STATUS_ACTIVE)->get()->filter(fn (User $u) => $u->hasPermission('projects.manage'));
            $url = 'https://'.DomainService::primaryHost($tenant).'/admin/projects/'.$project->id;
            foreach ($people as $person) {
                Notification::send($person, new ProjectDeadlineReminder("SETA dates coming up: {$project->name}", implode(' ', $due), $url));
                $sent++;
            }
        }

        // U7-2b: company access ending within 14 days (once per access).
        foreach ($this->companies->endingSoon() as $access) {
            $people ??= User::query()->where('status', User::STATUS_ACTIVE)->get()->filter(fn (User $u) => $u->hasPermission('projects.manage'));
            $url = 'https://'.DomainService::primaryHost($tenant).'/admin/projects/'.$access->project_id;
            foreach ($people as $person) {
                Notification::send($person, new ProjectDeadlineReminder("Company access ending: {$access->company->name}",
                    "{$access->name} ({$access->company->name}) can see {$access->project->name} until {$access->ends_on->format('j F Y')}. Extend the access if they still need it.", $url));
                $sent++;
            }
            $access->update(['warned_at' => now()]);
        }

        return $sent;
    }
}
