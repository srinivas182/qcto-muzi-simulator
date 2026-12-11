<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Avatar\AvatarVideos;
use App\Avatar\PresenterTrials;
use App\Http\Controllers\Controller;
use App\Models\PresenterTrial;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * HQ → Presenter trial (Sprint A3): make a few lesson intros at HeyGen and Synthesia, share a blind link with the
 * prospect, then see which service they picked.
 */
final class PresenterTrialController extends Controller
{
    public function __construct(private readonly PresenterTrials $trials, private readonly AvatarVideos $videos) {}

    public function index(Request $request): JsonResponse
    {
        $programme = (string) $request->query('programme', 'technical-support');

        return response()->json(['data' => [
            'trials' => $this->trials->all(),
            'tally' => $this->trials->tally(),
            'services' => collect(AvatarVideos::PROVIDERS)->mapWithKeys(fn ($p) => [$p => $this->videos->configuredFor($p)])->all(),
            'link_expires' => $this->trials->linkExpires(),
            'suggestions' => preg_match('/^[a-z0-9-]{2,60}$/', $programme) === 1 ? $this->trials->suggestions($programme) : [],
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'presenter' => ['required', Rule::in(['thandi', 'sipho'])],
            'topics' => ['required', 'array', 'min:1', 'max:'.PresenterTrials::MAX_TOPICS],
            'topics.*.title' => ['required', 'string', 'max:160'],
            // About a minute of speech at most, so a trial costs a few minutes per service.
            'topics.*.script' => ['required', 'string', 'min:20', 'max:900'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        $made = $this->trials->start(array_values($data['topics']), $data['presenter'], $actor);

        return response()->json(['data' => ['started' => count($made), 'trials' => $this->trials->all()]], 202);
    }

    public function upload(Request $request, PresenterTrial $trial): JsonResponse
    {
        $data = $request->validate([
            'service' => ['required', Rule::in(AvatarVideos::PROVIDERS)],
            'file' => ['required', 'file', 'max:51200'], // type and size checked by ContentAssets (a video, small enough for phones)
        ]);
        /** @var User $actor */
        $actor = $request->user();
        $this->trials->upload($trial, $data['service'], $data['file'], $actor);

        return response()->json(['data' => ['trials' => $this->trials->all()]]);
    }

    public function destroy(Request $request, PresenterTrial $trial): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->trials->remove($trial, $actor);

        return response()->json(['data' => ['trials' => $this->trials->all()]]);
    }

    /** A new blind link for the reviewer (shown once). */
    public function link(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $token = $this->trials->newLink($actor);

        return response()->json(['data' => ['path' => "/presenter-trial/{$token}", 'expires' => $this->trials->linkExpires()]]);
    }
}
