<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Avatar\AvatarVideos;
use App\Avatar\TrainerPresenters;
use App\Http\Controllers\Controller;
use App\Models\AcademyPresenter;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * HQ → Trainer presenters (Sprint A4): check each academy's consent, make the trainer's copy at the presenter
 * service (the trainer records it themself), enter its look, and confirm copies are deleted after a withdrawal.
 */
final class TrainerPresenterAdminController extends Controller
{
    public function __construct(private readonly TrainerPresenters $presenters, private readonly AvatarVideos $videos, private readonly TenantContext $context) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => [
            'presenters' => $this->presenters->forHq(),
            'services' => collect(AvatarVideos::PROVIDERS)->mapWithKeys(fn ($p) => [$p => $this->videos->configuredFor($p)])->all(),
        ]]);
    }

    public function activate(Request $request, string $presenter): JsonResponse
    {
        $data = $request->validate([
            'service' => ['required', Rule::in(AvatarVideos::PROVIDERS)],
            // HeyGen "avatar_id|voice_id"; Synthesia "avatar_id|background_id".
            'look' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9_\-.]{2,90}\|[A-Za-z0-9_\-.]{2,90}$/'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        $this->withPresenter($presenter, fn (AcademyPresenter $p) => $this->presenters->activate($p, $data['service'], $data['look'], $actor));

        return $this->index();
    }

    public function copyDeleted(Request $request, string $presenter): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->withPresenter($presenter, fn (AcademyPresenter $p) => $this->presenters->copyDeleted($p, $actor));

        return $this->index();
    }

    public function consent(string $presenter): StreamedResponse
    {
        $p = $this->context->runAs(null, fn () => AcademyPresenter::query()->findOrFail($presenter), platform: true);
        abort_unless(Storage::disk('local')->exists($p->consent_path), 404);

        return Storage::disk('local')->download($p->consent_path, $p->consent_name, ['Cache-Control' => 'private, no-store']);
    }

    /** Runs as the presenter's own academy, so its audit entries and checks land there. */
    private function withPresenter(string $id, callable $fn): void
    {
        $p = $this->context->runAs(null, fn () => AcademyPresenter::query()->with('tenant')->findOrFail($id), platform: true);
        $this->context->runAs($p->tenant, fn () => $fn($p));
    }
}
