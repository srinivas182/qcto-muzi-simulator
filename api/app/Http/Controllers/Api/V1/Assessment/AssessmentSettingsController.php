<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Assessment;

use App\Ai\Claude;
use App\Assessment\CameraChecks;
use App\Assessment\EvidenceStore;
use App\Assessment\Moderations;
use App\Assistant\Assistant;
use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Learning\Roleplay;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The provider's assessment settings: whether tests may use the camera check (5.1c), and AI customer roleplay (6.3b). */
final class AssessmentSettingsController extends Controller
{
    public function show(TenantContext $context): JsonResponse
    {
        $tenant = $context->tenant() ?? throw new NotFoundHttpException;

        return response()->json(['data' => ['camera_checks' => $tenant->settings['camera_checks'] ?? ['on' => false],
            'ai_roleplay' => ($tenant->settings['ai_roleplay'] ?? ['on' => false]) + ['available' => app(Claude::class)->configured()], 'moderation_rate' => Moderations::rate($tenant),
            // J3a: the Ask assistant is on unless the provider switches it off.
            'assistant' => ['on' => Assistant::enabledFor($tenant), 'available' => app(Claude::class)->configured()], 'storage' => EvidenceStore::usage()]]);
    }

    public function update(Request $request, TenantContext $context, CameraChecks $camera, Roleplay $roleplay): JsonResponse
    {
        $tenant = $context->tenant() ?? throw new NotFoundHttpException;
        $data = $request->validate([
            'camera_checks' => ['required_without_all:ai_roleplay,assistant', 'boolean'], 'accept_dpia' => ['required_if:camera_checks,true', 'accepted_if:camera_checks,true'],
            // Sprint 6.3b: AI customer roleplay. Turning it on needs the platform's AI key.
            'ai_roleplay' => ['sometimes', 'boolean'],
            'assistant' => ['sometimes', 'boolean'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        isset($data['camera_checks']) && $camera->configure($tenant, (bool) $data['camera_checks'], $actor);
        if (isset($data['ai_roleplay'])) {
            if ($data['ai_roleplay'] && ! app(Claude::class)->configured()) {
                throw ValidationException::withMessages(['ai_roleplay' => 'AI roleplay needs the platform’s AI key. Ask '.config('app.name').' support to set it up.']);
            }
            $roleplay->configure($tenant->refresh(), (bool) $data['ai_roleplay'], $actor);
        }

        if (isset($data['assistant'])) {
            $tenant->refresh();
            $settings = $tenant->settings;
            $settings['assistant'] = ['off' => ! $data['assistant'], 'by' => $actor->name, 'at' => now()->toIso8601String()];
            $tenant->update(['settings' => $settings]);
            app(AuditLogger::class)->record('assistant.'.($data['assistant'] ? 'on' : 'off'), $tenant, null, [], $actor);
        }

        return $this->show($context);
    }
}
