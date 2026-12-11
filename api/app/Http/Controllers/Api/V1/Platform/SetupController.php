<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Ai\Claude;
use App\Avatar\AvatarVideos;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ProgrammeVersion;
use App\Models\Tenant;
use App\Platform\MailSettings;
use App\Programmes\ReviewQueue;
use App\Speech\Speech;
use Illuminate\Http\JsonResponse;

/**
 * W11: HQ's set-up checklist on the HQ home. Each step says whether it is done, why it matters, and where to do it,
 * so a new HQ admin knows exactly what to configure and in which order. Counts only; no learner data.
 */
final class SetupController extends Controller
{
    public function index(MailSettings $mail, Claude $ai, Speech $speech, AvatarVideos $avatar, ReviewQueue $queue): JsonResponse
    {
        $mail->apply();
        $academies = Tenant::query()->count();
        $sites = Tenant::query()->whereNotNull('site')->count();
        $versions = ProgrammeVersion::query()->where('status', ProgrammeVersion::PUBLISHED)->pluck('id');
        $sims = Activity::query()->whereIn('programme_version_id', $versions)->where('kind', Activity::SCENARIO)->where('status', Activity::PUBLISHED)
            ->selectRaw('programme_version_id, count(*) as n')->groupBy('programme_version_id')->pluck('n', 'programme_version_id');
        $full = $sims->filter(fn ($n) => (int) $n >= 25)->count();
        $waiting = count($queue->items());

        $steps = [
            ['id' => 'email', 'done' => (bool) $mail->present()['ready'], 'to' => '/hq/settings#email', 'required' => true],
            ['id' => 'ai', 'done' => $ai->configured(), 'to' => '/hq/settings#ai', 'required' => true],
            ['id' => 'academy', 'done' => $academies > 0, 'to' => '/hq/providers', 'required' => true, 'count' => $academies],
            ['id' => 'website', 'done' => $sites > 0, 'to' => '/hq/providers', 'required' => true, 'count' => $sites],
            ['id' => 'simulators', 'done' => $versions->count() > 0 && $full === $versions->count(), 'to' => '/hq/studio/scenarios', 'required' => false, 'count' => $full, 'of' => $versions->count()],
            ['id' => 'review', 'done' => $waiting === 0, 'to' => '/hq/review', 'required' => false, 'count' => $waiting],
            ['id' => 'voices', 'done' => $speech->configured('en'), 'to' => '/hq/settings#voices', 'required' => false],
            ['id' => 'avatar', 'done' => $avatar->configured(), 'to' => '/hq/settings#avatar', 'required' => false],
        ];

        return response()->json(['data' => ['steps' => $steps, 'done' => count(array_filter($steps, fn ($s) => $s['done'])), 'total' => count($steps)]]);
    }
}
