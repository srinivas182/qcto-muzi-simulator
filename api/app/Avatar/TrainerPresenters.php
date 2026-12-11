<?php

declare(strict_types=1);

namespace App\Avatar;

use App\Audit\AuditLogger;
use App\Jobs\MakeTrainerVideo;
use App\Learning\LessonContent;
use App\Models\AcademyPresenter;
use App\Models\Activity;
use App\Models\ContentAsset;
use App\Models\LicencePool;
use App\Models\PresenterProgramme;
use App\Models\PresenterVideo;
use App\Models\Programme;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sprint A4 "Trainer presenters": an academy's own trainers present its lesson intros instead of the stock
 * presenters. A trainer's video copy is biometric personal information (POPIA), so:
 *  - the academy uploads the trainer's signed consent first (kept on the private disk, never public);
 *  - HQ makes the copy at the presenter service (the trainer records it themself) and enters its look;
 *  - withdrawing, or the consent's expiry date, removes the trainer from every lesson at once, deletes their lesson
 *    videos, and asks HQ to delete the copy at the service;
 *  - only the lesson script goes to the service.
 * The academy's learners see the trainer's version; every other academy keeps the stock presenter.
 */
final class TrainerPresenters
{
    /** At most this many intros are made per programme in one go (a cost guard). */
    public const MAX_VIDEOS = 80;

    public function __construct(
        private readonly AvatarVideos $videos,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    /** @return list<array<string, mixed>> this academy's trainer presenters */
    public function list(): array
    {
        $counts = PresenterVideo::query()->selectRaw('presenter_id, status, count(*) as n')->groupBy('presenter_id', 'status')->get()
            ->groupBy('presenter_id')->map(fn ($rows) => $rows->pluck('n', 'status')->map(fn ($n) => (int) $n)->all());
        $programmes = PresenterProgramme::query()->get()->groupBy('presenter_id');

        return AcademyPresenter::query()->orderByRaw("case status when 'active' then 0 when 'pending' then 1 else 2 end")->orderBy('name')->get()
            ->map(fn (AcademyPresenter $p) => $this->present($p) + [
                'videos' => ['ready' => $counts[$p->id]['ready'] ?? 0, 'making' => $counts[$p->id]['making'] ?? 0, 'failed' => $counts[$p->id]['failed'] ?? 0],
                'programmes' => $programmes->get($p->id, collect())->pluck('programme_id')->values()->all(),
            ])->values()->all();
    }

    /**
     * The academy's licensed programmes, who presents each and what a trainer version would take.
     *
     * @return list<array<string, mixed>>
     */
    public function programmes(): array
    {
        $ids = LicencePool::query()->where('status', LicencePool::ACTIVE)->distinct()->pluck('programme_id');
        $assigned = PresenterProgramme::query()->pluck('presenter_id', 'programme_id');

        return Programme::query()->whereIn('id', $ids)->orderBy('title')->get()->map(function (Programme $p) use ($assigned) {
            $intros = $this->intros($p);

            return [
                'id' => $p->id, 'code' => $p->code, 'title' => $p->title, 'presenter_id' => $assigned[$p->id] ?? null,
                'intros' => $intros->count(),
                'minutes' => (int) ceil($intros->sum(fn ($i) => str_word_count($i['script'])) / 140),
            ];
        })->values()->all();
    }

    public function add(string $name, ?string $roleTitle, string $signedOn, ?string $expiresOn, UploadedFile $consent, User $actor): AcademyPresenter
    {
        $tenantId = (string) $this->context->tenantId();
        $ext = strtolower($consent->getClientOriginalExtension()) ?: 'pdf';
        $path = $consent->storeAs("presenter-consent/{$tenantId}", Str::uuid().'.'.$ext, 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['consent' => 'The consent document could not be saved. Try again.']);
        }
        $p = AcademyPresenter::query()->create([
            'name' => $name, 'role_title' => $roleTitle, 'status' => 'pending', 'consent_path' => $path,
            'consent_name' => mb_substr($consent->getClientOriginalName(), 0, 200), 'consent_signed_on' => $signedOn,
            'consent_expires_on' => $expiresOn, 'created_by' => $actor->id,
        ]);
        $this->audit->record('presenters.added', $p, null, ['consent_signed_on' => $signedOn, 'consent_expires_on' => $expiresOn], $actor);

        return $p;
    }

    /** HQ: the trainer has recorded their copy at the service; HQ enters its look and the presenter can be used. */
    public function activate(AcademyPresenter $p, string $service, string $look, User $actor): void
    {
        if (! in_array($p->status, ['pending', 'active'], true)) {
            throw ValidationException::withMessages(['look' => 'This trainer withdrew consent or it expired. Ask the academy to add them again with new consent.']);
        }
        if (! $this->videos->configuredFor($service)) {
            throw ValidationException::withMessages(['service' => 'Add that service\'s key in Settings → Presenter videos first.']);
        }
        $p->forceFill(['service' => $service, 'look' => $look, 'status' => 'active', 'activated_at' => $p->activated_at ?? now()])->save();
        $this->audit->record('presenters.activated', $p, null, ['service' => $service], $actor);
    }

    /**
     * The trainer presents this programme in this academy: make their version of every lesson intro that is missing.
     *
     * @return int how many intros were started
     */
    public function assign(AcademyPresenter $p, Programme $programme, User $actor): int
    {
        if (! $p->isActive()) {
            throw ValidationException::withMessages(['presenter' => 'This trainer is not ready yet: HQ makes their video copy first.']);
        }
        if (! LicencePool::query()->where('status', LicencePool::ACTIVE)->where('programme_id', $programme->id)->exists()) {
            throw ValidationException::withMessages(['programme' => 'Your academy has no licences for this programme.']);
        }
        $intros = $this->intros($programme);
        if ($intros->count() > self::MAX_VIDEOS) {
            throw ValidationException::withMessages(['programme' => 'This programme has more lesson intros than one trainer run can make. Ask HQ to split it.']);
        }
        PresenterProgramme::query()->updateOrCreate(['programme_id' => $programme->id], ['presenter_id' => $p->id]);
        $started = 0;
        foreach ($intros as $i) {
            $video = PresenterVideo::query()->firstOrCreate(
                ['presenter_id' => $p->id, 'activity_id' => $i['activity_id'], 'block_id' => $i['block_id'], 'script_hash' => $i['hash']],
                ['status' => 'making'],
            );
            if ($video->wasRecentlyCreated || $video->status === 'failed') {
                $video->forceFill(['status' => 'making', 'ref' => null])->save();
                MakeTrainerVideo::dispatch($video->id, (string) $this->context->tenantId());
                $started++;
            }
        }
        $this->audit->record('presenters.assigned', $p, null, ['programme' => $programme->code, 'started' => $started], $actor);

        return $started;
    }

    /** The programme goes back to the stock presenter at once (the trainer's videos are kept for a later change of mind). */
    public function unassign(Programme $programme, User $actor): void
    {
        $row = PresenterProgramme::query()->where('programme_id', $programme->id)->first();
        if ($row !== null) {
            $row->delete();
            $this->audit->record('presenters.unassigned', null, null, ['programme' => $programme->code], $actor);
        }
    }

    /**
     * Consent withdrawn or expired: the trainer leaves every lesson at once and their lesson videos are deleted.
     * The signed consent stays as the record of what was agreed; HQ is asked to delete the copy at the service.
     */
    public function withdraw(AcademyPresenter $p, string $reason, ?User $actor, string $status = 'withdrawn'): void
    {
        DB::transaction(function () use ($p, $reason, $status): void {
            PresenterProgramme::query()->where('presenter_id', $p->id)->delete();
            $videos = PresenterVideo::query()->where('presenter_id', $p->id)->get();
            $assets = ContentAsset::query()->whereIn('id', $videos->pluck('asset_id')->filter())->get();
            foreach ($assets as $a) {
                Storage::disk((string) config('content.disk'))->delete($a->path);
                $a->delete();
            }
            PresenterVideo::query()->where('presenter_id', $p->id)->delete();
            $p->forceFill(['status' => $status, 'withdrawn_at' => now(), 'withdrawn_reason' => mb_substr($reason, 0, 200)])->save();
        });
        $this->audit->record("presenters.{$status}", $p, null, ['reason' => mb_substr($reason, 0, 200)], $actor);
    }

    /** Daily: presenters whose consent has passed its end date are withdrawn, in every academy. */
    public function expireDue(): int
    {
        return (int) $this->context->runAs(null, function (): int {
            $due = AcademyPresenter::query()->whereIn('status', ['pending', 'active'])->whereNotNull('consent_expires_on')->whereDate('consent_expires_on', '<', today())->get();
            foreach ($due as $p) {
                $this->context->runAs($p->tenant, fn () => $this->withdraw($p, 'The trainer\'s consent reached its end date.', null, 'expired'));
            }

            return $due->count();
        }, platform: true);
    }

    /** HQ: the trainer's copy is deleted at the presenter service. */
    public function copyDeleted(AcademyPresenter $p, User $actor): void
    {
        $p->forceFill(['copy_deleted_at' => now()])->save();
        $this->audit->record('presenters.copy_deleted', $p, null, [], $actor);
    }

    /** @return list<array<string, mixed>> HQ: every academy's trainer presenters, newest first */
    public function forHq(): array
    {
        return $this->context->runAs(null, fn () => AcademyPresenter::query()->with('tenant:id,name')->latest()->limit(200)->get()
            ->map(fn (AcademyPresenter $p) => $this->present($p) + ['academy' => $p->tenant->name, 'service' => $p->service, 'look_set' => $p->look !== null])
            ->values()->all(), platform: true);
    }

    /**
     * What this academy's learner sees (English only, like the stock presenter videos): an intro the trainer has
     * made, for a programme the trainer presents, replaces the stock video and names the trainer.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, mixed>  $english  the activity's stored content (English scripts)
     * @return array{0: list<array<string, mixed>>, 1: list<string>} the blocks, and the extra asset ids to send
     */
    public static function apply(Activity $a, array $blocks, array $english): array
    {
        $tenantId = app(TenantContext::class)->tenantId();
        if ($tenantId === null || ! collect($blocks)->contains('type', 'avatar')) {
            return [$blocks, []];
        }
        $programmeId = $a->version->programme_id;
        $presenter = AcademyPresenter::query()->where('status', 'active')
            ->whereIn('id', PresenterProgramme::query()->where('programme_id', $programmeId)->select('presenter_id'))->first();
        if ($presenter === null) {
            return [$blocks, []];
        }
        $ready = PresenterVideo::query()->where('presenter_id', $presenter->id)->where('activity_id', $a->id)->where('status', 'ready')->get()
            ->keyBy(fn (PresenterVideo $v) => $v->block_id.'|'.$v->script_hash);
        $scripts = collect((array) ($english['blocks'] ?? []))->filter(fn ($b) => is_array($b) && ($b['type'] ?? '') === 'avatar')->mapWithKeys(fn ($b) => [(string) ($b['id'] ?? '') => (string) ($b['script'] ?? '')]);
        $extra = [];
        foreach ($blocks as $i => $b) {
            if (($b['type'] ?? '') !== 'avatar') {
                continue;
            }
            $video = $ready->get(((string) ($b['id'] ?? '')).'|'.sha1((string) ($scripts[(string) ($b['id'] ?? '')] ?? '')));
            if ($video !== null && $video->asset_id !== null) {
                $blocks[$i] = ['video_asset_id' => $video->asset_id, 'low_asset_id' => null, 'presenter_name' => $presenter->name] + $b;
                $extra[] = $video->asset_id;
            }
        }

        return [$blocks, $extra];
    }

    /** @return Collection<int, array{activity_id: string, block_id: string, script: string, hash: string}> */
    private function intros(Programme $programme): Collection
    {
        $version = $programme->published()->first();
        if ($version === null) {
            return collect();
        }

        return Activity::query()->where('programme_version_id', $version->id)->where('kind', Activity::LESSON)->where('status', Activity::PUBLISHED)->orderBy('position')->get()
            ->flatMap(fn (Activity $a) => collect(LessonContent::localise($a->content ?? [], 'en'))
                ->filter(fn ($b) => ($b['type'] ?? '') === 'avatar' && trim((string) ($b['script'] ?? '')) !== '' && ($b['id'] ?? '') !== '')
                ->map(fn ($b) => ['activity_id' => $a->id, 'block_id' => (string) $b['id'], 'script' => (string) $b['script'], 'hash' => sha1((string) $b['script'])]))
            ->values();
    }

    /** @return array<string, mixed> */
    private function present(AcademyPresenter $p): array
    {
        return [
            'id' => $p->id, 'name' => $p->name, 'role_title' => $p->role_title, 'status' => $p->status,
            'consent_signed_on' => $p->consent_signed_on->toDateString(), 'consent_expires_on' => $p->consent_expires_on?->toDateString(),
            'consent_name' => $p->consent_name, 'withdrawn_at' => $p->withdrawn_at?->toIso8601String(), 'withdrawn_reason' => $p->withdrawn_reason,
            'copy_deleted_at' => $p->copy_deleted_at?->toIso8601String(), 'created_at' => $p->created_at->toIso8601String(),
        ];
    }
}
