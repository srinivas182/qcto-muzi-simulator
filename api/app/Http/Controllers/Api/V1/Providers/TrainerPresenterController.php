<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Providers;

use App\Avatar\TrainerPresenters;
use App\Http\Controllers\Controller;
use App\Models\AcademyPresenter;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Academy → Trainer presenters (Sprint A4): add a trainer with their signed consent, choose which programme they
 * present, withdraw them. HQ makes the trainer's video copy in between (Platform\TrainerPresenterAdminController).
 */
final class TrainerPresenterController extends Controller
{
    public function __construct(private readonly TrainerPresenters $presenters) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => [
            'presenters' => $this->presenters->list(),
            'programmes' => $this->presenters->programmes(),
            'max_videos' => TrainerPresenters::MAX_VIDEOS,
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'role_title' => ['nullable', 'string', 'max:120'],
            'consent' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'consent_signed_on' => ['required', 'date', 'before_or_equal:today'],
            'consent_expires_on' => ['nullable', 'date', 'after:today', 'after:consent_signed_on'],
            // The academy confirms what the consent covers (POPIA: biometric information needs the person's own consent).
            'confirm_signed' => ['accepted'],
            'confirm_withdraw' => ['accepted'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        $p = $this->presenters->add($data['name'], $data['role_title'] ?? null, $data['consent_signed_on'], $data['consent_expires_on'] ?? null, $data['consent'], $actor);

        return response()->json(['data' => ['id' => $p->id, 'presenters' => $this->presenters->list()]], 201);
    }

    public function consent(AcademyPresenter $presenter): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($presenter->consent_path), 404);

        return Storage::disk('local')->download($presenter->consent_path, $presenter->consent_name, ['Cache-Control' => 'private, no-store']);
    }

    public function withdraw(Request $request, AcademyPresenter $presenter): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        abort_if(in_array($presenter->status, ['withdrawn', 'expired'], true), 422, 'This trainer is already withdrawn.');
        /** @var User $actor */
        $actor = $request->user();
        $this->presenters->withdraw($presenter, $data['reason'], $actor);

        return response()->json(['data' => ['presenters' => $this->presenters->list(), 'programmes' => $this->presenters->programmes()]]);
    }

    /** Choose who presents a programme: a trainer, or nobody (the stock presenter). */
    public function assign(Request $request, Programme $programme): JsonResponse
    {
        $data = $request->validate(['presenter_id' => ['nullable', 'uuid', Rule::exists('academy_presenters', 'id')]]);
        /** @var User $actor */
        $actor = $request->user();
        $started = 0;
        if (($data['presenter_id'] ?? null) === null) {
            $this->presenters->unassign($programme, $actor);
        } else {
            $started = $this->presenters->assign(AcademyPresenter::query()->findOrFail($data['presenter_id']), $programme, $actor);
        }

        return response()->json(['data' => ['started' => $started, 'presenters' => $this->presenters->list(), 'programmes' => $this->presenters->programmes()]]);
    }
}
