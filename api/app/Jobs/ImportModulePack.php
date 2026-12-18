<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Programme;
use App\Models\User;
use App\Programmes\ModulePack;
use App\Programmes\PackImports;
use App\Programmes\ProgrammeLaunch;
use App\Programmes\ProgrammeRoute;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * 16 Dec 2026: imports a module pack in the background (ModulePack), then, for "Import, build and publish", starts the
 * one-click launch. The result or the reason it failed stays on the Build page (PackImports).
 */
final class ImportModulePack implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 1700;

    public function __construct(
        public readonly string $programmeId,
        public readonly string $path,
        public readonly string $name,
        public readonly bool $publish,
        public readonly string $actorId,
    ) {}

    public function handle(ModulePack $pack, PackImports $imports, ProgrammeLaunch $launch): void
    {
        @ini_set('memory_limit', '1536M');
        set_time_limit(0);
        // The worker has no request: look the programme and HQ person up as the platform.
        [$programme, $actor] = app(TenantContext::class)->runAs(null, fn () => [Programme::query()->find($this->programmeId), User::query()->find($this->actorId)], platform: true);
        try {
            if (! $programme instanceof Programme || ! $actor instanceof User) {
                return;
            }
            $imports->put($programme->id, ['status' => 'reading', 'file' => $this->name, 'publish' => $this->publish]);
            $report = $pack->import($programme, Storage::disk('local')->path($this->path), $this->name, $this->publish, $actor);
            // U2-3: "Import, build and publish" is the only click: lessons, simulators and quizzes are then built with AI
            // and go live in the background (no videos).
            if ($this->publish && ($report['status'] ?? null) === 'published' && app(TenantContext::class)->runAs(null, fn () => $actor->hasPermission('roles.manage_platform'), platform: true)) {
                try {
                    $launch->start($programme->refresh(), $actor);
                    $report['launched'] = true;
                } catch (ValidationException) {
                    $report['launched'] = false; // already building, or paused: the Launch card says which
                }
            }
            // U7-0: the route the curriculum points to (QCTO or legacy), for HQ to confirm on the programme.
            $report['route'] = app(TenantContext::class)->runAs(null, fn () => ProgrammeRoute::present($programme->refresh()), platform: true);
            $imports->put($programme->id, ['status' => 'done', 'file' => $this->name, 'report' => $report]);
        } catch (ValidationException $e) {
            $imports->put($this->programmeId, ['status' => 'failed', 'file' => $this->name, 'message' => (string) collect($e->errors())->flatten()->first()]);
        } catch (Throwable $e) {
            report($e);
            $imports->put($this->programmeId, ['status' => 'failed', 'file' => $this->name, 'message' => 'The pack could not be read: '.mb_substr($e->getMessage(), 0, 300)]);
        } finally {
            PackImports::forget($this->path);
        }
    }

    public function failed(?Throwable $e): void
    {
        app(PackImports::class)->put($this->programmeId, ['status' => 'failed', 'file' => $this->name, 'message' => 'The import stopped unexpectedly (time or memory). Upload the pack again; if it happens twice, send us the server log.']);
        PackImports::forget($this->path);
    }
}
