<?php

declare(strict_types=1);

namespace App\Programmes;

use App\Assessment\FinalPractical;
use App\Avatar\AvatarVideos;
use App\Jobs\LaunchProgramme;
use App\Models\OutcomeCrosswalk;
use App\Models\Programme;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * One-click "Launch programme" (Srini, 13 Dec 2026: "it's very very difficult to launch a programme, so many manual
 * steps"). In the background, with a checklist HQ can watch:
 *  1. live: pilot go-live: every lesson, simulator and knowledge test goes live (PilotLive);
 *  2. link: content tagged with earlier outcomes is linked to the curriculum: the AI proposes, the links are applied
 *     as "linked by AI" (an expert confirms or removes them later; nobody is recorded as having confirmed);
 *  3. gaps: every outcome still missing a lesson, simulator or questions gets an AI draft, published as it is made
 *     (ProgrammeBuild, one item at a time);
 *  3b. final: the final practical (FinalPractical): a real job per skill family and a workplace observation;
 *  4. web: the academies' websites offer a preview per skill family (1 open, 2 free) where HQ has not chosen;
 *  5. videos (when asked): every live lesson gets a presenter intro written by AI and its video (PresenterIntros).
 * Each step that fails is recorded and the launch carries on; running it again only does what is still missing.
 */
final class ProgrammeLaunch
{
    public const STEPS = ['live', 'link', 'gaps', 'final', 'web'];

    /** 13 Dec 2026: with "presenter videos" ticked, every live lesson also gets its intro and video. */
    public const VIDEO_STEP = 'videos';

    public function __construct(
        private readonly PilotLive $pilot,
        private readonly Crosswalk $crosswalk,
        private readonly ProgrammeBuild $build,
        private readonly WebsitePreview $preview,
        private readonly PresenterIntros $intros,
        private readonly FinalPractical $final,
        private readonly AvatarVideos $avatar,
        private readonly TenantContext $context,
    ) {}

    public static function key(string $programmeId): string
    {
        return "programme-launch:{$programmeId}";
    }

    /** A launch with no progress for this long has stopped (the worker restarted or the job crashed): it can run again. */
    public const STALL_MINUTES = 20;

    /** @return array<string, mixed>|null */
    public function state(Programme $programme): ?array
    {
        $s = Cache::get(self::key($programme->id));
        if (! is_array($s)) {
            return null;
        }
        // 13 Dec 2026: a launch that never moved stayed "running" for hours and the button could not be pressed.
        $last = $s['touched'] ?? $s['at'] ?? null;
        if (($s['status'] ?? '') === 'running' && is_string($last) && Carbon::parse($last)->diffInMinutes(now()) >= self::STALL_MINUTES) {
            $s['status'] = 'stalled';
        }

        return $s;
    }

    /** The background job crashed (LaunchProgramme::failed): say so on the card instead of spinning. */
    public function crashed(string $programmeId, string $reason): void
    {
        $s = Cache::get(self::key($programmeId));
        if (is_array($s)) {
            foreach ((array) ($s['steps'] ?? []) as $k => $st) {
                if (in_array($st['status'] ?? '', ['waiting', 'running'], true)) {
                    $s['steps'][$k] = ['status' => 'failed', 'note' => $reason];
                }
            }
            Cache::put(self::key($programmeId), ['status' => 'partial', 'touched' => now()->toIso8601String()] + $s, now()->addDays(3));
        }
    }

    /** @return array<string, mixed> */
    public function start(Programme $programme, User $actor, bool $videos = false): array
    {
        $running = $this->state($programme);
        if (($running['status'] ?? '') === 'running') {
            throw ValidationException::withMessages(['launch' => 'This programme is already launching.']);
        }
        if (ProgrammeStatus::paused($programme)) {
            throw ValidationException::withMessages(['launch' => 'This programme is paused. Resume it first.']);
        }
        if ($programme->published()->first() === null) {
            throw ValidationException::withMessages(['launch' => 'Publish a version of the programme first.']);
        }
        $state = ['status' => 'running', 'at' => now()->toIso8601String(), 'touched' => now()->toIso8601String(), 'by' => $actor->name, 'videos' => $videos,
            'steps' => array_fill_keys($videos ? [...self::STEPS, self::VIDEO_STEP] : self::STEPS, ['status' => 'waiting', 'note' => null])];
        Cache::put(self::key($programme->id), $state, now()->addDays(3));
        LaunchProgramme::dispatch($programme->id, $actor->id, $videos);

        return $state;
    }

    /** The launch itself (run by the LaunchProgramme job). */
    public function run(Programme $programme, User $actor, bool $videos): void
    {
        $this->step($programme, 'live', function () use ($programme, $actor): string {
            $r = $this->pilot->set($programme, true, $actor);

            return "{$r['lessons']} lessons, {$r['simulators']} simulators and {$r['tests']} tests went live".($r['held'] === [] ? '.' : '; held: '.implode(', ', $r['held']).'.');
        });
        $this->step($programme, 'link', function () use ($programme, $actor): string {
            $view = $this->crosswalk->view($programme);
            if ($view['sources'] === []) {
                return 'Nothing to link: all content is tagged with this curriculum.';
            }
            // U2-4e: the links MCS drew come first, so a pack links its content even before the AI key is set.
            $mcs = $this->crosswalk->applyBuiltIn($programme, $actor);
            $n = 0;
            $noAi = false;
            try {
                $this->crosswalk->propose($programme, $actor);
                $n = $this->crosswalk->applyProposed($programme, $actor);
            } catch (ValidationException) {
                $noAi = true; // no AI key (or the AI is down): the MCS links stand, and the rest wait for the AI or an expert
            }
            $left = $this->crosswalk->view($programme)['sources'];
            $none = count(array_filter($left, fn (array $s) => ! array_intersect(OutcomeCrosswalk::LINKING, array_column($s['links'], 'status'))));

            return ($mcs > 0 ? "{$mcs} links from the MCS map, " : '')."{$n} links applied by AI, awaiting an expert"
                .($none > 0 ? "; {$none} earlier outcomes matched nothing".($noAi ? ' (add the AI key in HQ → Integrations to propose them)' : '').'.' : '.');
        });
        $this->step($programme, 'gaps', function () use ($programme, $actor, $videos): string {
            try {
                $s = $this->build->start($programme, ProgrammeBuild::KINDS, $actor, $videos);

                return "{$s['total']} items being drafted by AI and published one by one (see the Production tab).";
            } catch (ValidationException $e) {
                return (string) collect($e->errors())->flatten()->first();
            }
        });
        $this->step($programme, 'final', function () use ($programme, $actor): string {
            $r = $this->final->build($programme, $actor);

            return $r['tasks'] === 0 ? 'The final practical is already in the assessment plan.'
                : 'Added: '.implode(', ', array_map(fn (string $f) => "a real job for {$f}", $r['families'])).($r['observation'] ? ($r['families'] === [] ? '' : '; ').'the workplace observation checklist' : '').'.';
        });
        $this->step($programme, 'web', function () use ($programme): string {
            $n = $this->preview->autoOffer($programme);
            $this->preview->prefer3d($programme); // a 3D job is the one anyone can try (14 Dec 2026)

            return $n.' simulators offered on the academies\' websites.';
        });
        if ($videos) {
            $this->step($programme, self::VIDEO_STEP, function () use ($programme, $actor): string {
                $n = $this->intros->forProgramme($programme, $actor);
                if ($n === 0) {
                    return 'Every live lesson already has its presenter video.';
                }

                return $this->avatar->configured()
                    ? "{$n} lessons: the AI writes each presenter intro, then the video is made and published (a few minutes each; new lessons get theirs as they are drafted)."
                    : "{$n} lessons got a presenter intro written by AI (the narrator speaks it). Add the HeyGen or Synthesia key in HQ Settings, then run again for the videos.";
            });
        }
        $state = $this->state($programme) ?? [];
        /** @var array<string, array{status: string, note: string|null}> $steps */
        $steps = (array) ($state['steps'] ?? []);
        $failed = in_array('failed', array_column($steps, 'status'), true);
        Cache::put(self::key($programme->id), ['status' => $failed ? 'partial' : 'done'] + $state, now()->addDays(3));
    }

    private function step(Programme $programme, string $step, callable $do): void
    {
        $this->mark($programme, $step, 'running', null);
        try {
            $note = $this->context->runAs(null, fn () => $do(), platform: true);
            $this->mark($programme, $step, 'done', (string) $note);
        } catch (Throwable $e) {
            report($e);
            $this->mark($programme, $step, 'failed', $e instanceof ValidationException ? (string) collect($e->errors())->flatten()->first() : 'Something went wrong; try again.');
        }
    }

    private function mark(Programme $programme, string $step, string $status, ?string $note): void
    {
        $state = $this->state($programme) ?? ['status' => 'running', 'steps' => []];
        $state['steps'][$step] = ['status' => $status, 'note' => $note];
        $state['touched'] = now()->toIso8601String();
        Cache::put(self::key($programme->id), $state, now()->addDays(3));
    }
}
