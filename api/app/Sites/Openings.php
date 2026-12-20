<?php

declare(strict_types=1);

namespace App\Sites;

use App\Audit\AuditLogger;
use App\Models\Application;
use App\Models\Company;
use App\Models\Opening;
use App\Models\Programme;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * OB-7 (Srini, 20 Dec 2026): learnership openings. Each has its own page on the academy's website and its own apply
 * link; an application from it is tagged with the opening and its SETA project, so staff can sort applicants per
 * project. The host company sees an applicant's CV only when the applicant agreed to share it.
 */
final class Openings
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Create or change an opening.
     *
     * @param  array{title: string, programme: string, project_id?: string|null, centre_id?: string|null, company_id?: string|null, summary?: string|null, requirements?: string|null, seats?: int|null, closes_on?: string|null, status?: string}  $data
     */
    public function save(?Opening $opening, array $data, User $by): Opening
    {
        $programme = Programme::query()->where('code', $data['programme'])->first()
            ?? throw ValidationException::withMessages(['programme' => 'Pick a programme.']);
        $project = isset($data['project_id']) ? Project::query()->find($data['project_id']) : null;
        if (isset($data['project_id']) && $project === null) {
            throw ValidationException::withMessages(['project_id' => 'Pick one of your projects.']);
        }
        if ($project !== null && ! in_array($programme->id, $project->programme_ids, true)) {
            throw ValidationException::withMessages(['programme' => "This programme isn't part of {$project->name}."]);
        }
        $company = array_key_exists('company_id', $data) ? $data['company_id'] : $opening?->company_id;
        if ($company !== null && ($project === null || ! $project->companies()->whereKey($company)->exists())) {
            throw ValidationException::withMessages(['company_id' => 'Pick a company on this project.']);
        }
        // A change sends only what changes: a field left out keeps its value (sent as null, it is cleared).
        $keep = fn (string $k): mixed => array_key_exists($k, $data) ? $data[$k] : $opening?->getAttribute($k);
        $values = [
            'title' => trim($data['title']), 'programme_id' => $programme->id, 'project_id' => $project?->id, 'centre_id' => $keep('centre_id'),
            'company_id' => $keep('company_id'), 'summary' => $keep('summary'), 'requirements' => $keep('requirements'),
            'seats' => $keep('seats'), 'closes_on' => $keep('closes_on'), 'status' => $data['status'] ?? ($opening->status ?? 'draft'),
        ];
        if ($opening === null) {
            $opening = Opening::query()->create($values + ['slug' => $this->slug($values['title']), 'created_by' => $by->id]);
            $this->audit->record('openings.created', $opening, null, ['project' => $project?->id], $by);
        } else {
            $before = $opening->only(['title', 'status', 'closes_on', 'seats']);
            $opening->update($values);
            $this->audit->record('openings.updated', $opening, ['before' => $before, 'after' => $opening->only(['title', 'status', 'closes_on', 'seats'])], [], $by);
        }

        return $opening->refresh();
    }

    /** @return Collection<int, Opening> openings taking applications now, newest first */
    public static function taking(): Collection
    {
        return Opening::query()->with(['programme', 'project', 'company', 'centre'])->where('status', 'open')
            ->where(fn ($q) => $q->whereNull('closes_on')->orWhere('closes_on', '>=', now()->toDateString()))->latest()->get();
    }

    /** An opening by its link (any status; the page says when it has closed). */
    public static function bySlug(string $slug): ?Opening
    {
        return Opening::query()->with(['programme', 'project', 'company', 'centre'])->where('slug', Str::lower($slug))->first();
    }

    /** @return array<string, mixed> for staff */
    public static function present(Opening $o): array
    {
        $apps = Application::query()->where('opening_id', $o->id);

        return [
            'id' => $o->id, 'slug' => $o->slug, 'title' => $o->title, 'summary' => $o->summary, 'requirements' => $o->requirements, 'seats' => $o->seats,
            'closes_on' => $o->closes_on?->toDateString(), 'status' => $o->status, 'taking' => $o->taking(),
            'programme' => ['code' => $o->programme->code, 'title' => $o->programme->title],
            'project' => $o->project === null ? null : ['id' => $o->project->id, 'name' => $o->project->name, 'seta' => $o->project->funding_seta, 'type' => $o->project->type],
            'company' => $o->company === null ? null : ['id' => $o->company->id, 'name' => $o->company->name], 'centre' => $o->centre === null ? null : ['id' => $o->centre->id, 'name' => $o->centre->name],
            'applications' => (clone $apps)->count(), 'new' => (clone $apps)->where('status', 'new')->count(), 'cv_shared' => (clone $apps)->whereNotNull('cv_share_consent_at')->count(),
            'path' => '/openings/'.$o->slug, 'apply_path' => '/apply?opening='.$o->slug,
        ];
    }

    /** Whether the host company may see this applicant's CV (they agreed, the CV is there, and it's that company's opening or project). */
    public static function cvSharedWith(Application $a, ?Company $company): bool
    {
        if ($company === null || $a->cv_path === null || $a->cv_share_consent_at === null) {
            return false;
        }
        $opening = $a->opening_id !== null ? Opening::query()->find($a->opening_id) : null;
        if ($opening?->company_id !== null) {
            return $opening->company_id === $company->id;
        }

        return $a->project_id !== null && Project::query()->whereKey($a->project_id)->whereHas('companies', fn ($q) => $q->whereKey($company->id))->exists();
    }

    private function slug(string $title): string
    {
        $base = Str::limit(Str::slug($title), 60, '') ?: 'learnership';
        $slug = $base;
        for ($n = 2; Opening::query()->where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
