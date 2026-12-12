<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Assistant;

use App\Assistant\Assistant;
use App\Http\Controllers\Controller;
use App\Models\SupportSession;
use App\Models\User;
use App\Speech\Speech;
use App\Speech\SpeechFailed;
use App\Speech\Transcriber;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/** J3a "Ask": the assistant's status, questions, speech to text, and reading an answer aloud. Nothing is stored. */
final class AssistantController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly Assistant $assistant) {}

    public function show(Request $request, Transcriber $ears, Speech $speech): JsonResponse
    {
        $user = $this->user($request);

        return response()->json(['data' => [
            'enabled' => $this->enabled($request),
            'available' => $this->assistant->available(),
            'left' => $this->assistant->left($user, $this->permissions($user)),
            'listen' => $ears->configured() ? array_keys(Transcriber::LOCALES) : [],
            'speak' => array_values(array_filter(Speech::LANGS, fn (string $l) => $speech->configured($l))),
        ]]);
    }

    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'min:2', 'max:600'],
            'page' => ['sometimes', 'nullable', 'string', 'max:300'],
            'locale' => ['sometimes', 'string', 'in:en,af,zu,xh'],
            'history' => ['sometimes', 'array', 'max:6'],
            'history.*.q' => ['required', 'string', 'max:600'],
            'history.*.a' => ['required', 'string', 'max:2000'],
        ]);
        $this->guard($request);
        $user = $this->user($request);
        $permissions = $this->permissions($user);
        $page = (string) ($data['page'] ?? '');
        if (Assistant::daily($permissions) === Assistant::DAILY_LEARNER && preg_match('#/(assessments|tests?)(/|$)#', $page) === 1) {
            return response()->json(['message' => 'Ask is switched off during assessments. Good luck!'], 403);
        }
        try {
            $answer = $this->assistant->ask($user, $this->context->isPlatform() ? 'platform' : 'tenant', $permissions, $data['question'], $page, $data['locale'] ?? 'en', array_values($data['history'] ?? []));
        } catch (RuntimeException $e) {
            report($e);

            return response()->json(['message' => 'Ask is not available right now. Try again in a few minutes.'], 503);
        }
        if ($answer === null) {
            return response()->json(['message' => 'You have used today\'s '.Assistant::daily($permissions).' questions. Ask again tomorrow.'], 429);
        }

        return response()->json(['data' => $answer]);
    }

    /** Speech to text: the recording is sent to the speech service once and not kept. */
    public function listen(Request $request, Transcriber $ears): JsonResponse
    {
        $data = $request->validate([
            'audio' => ['required', 'file', 'max:2048'],
            'locale' => ['sometimes', 'string', 'in:en,af,zu,xh'],
        ]);
        $this->guard($request);
        $lang = $data['locale'] ?? 'en';
        if (! $ears->configured() || ! Transcriber::supports($lang)) {
            return response()->json(['message' => 'Speaking is not available in this language yet. Please type your question.'], 422);
        }
        $file = $request->file('audio');
        abort_unless($file instanceof UploadedFile, 422);
        try {
            $text = $ears->text((string) file_get_contents($file->getRealPath()), (string) ($file->getMimeType() ?: 'audio/webm'), $lang);
        } catch (SpeechFailed $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        return response()->json(['data' => ['text' => $text]]);
    }

    /** Reads an answer aloud. The audio is made on request and not stored (answers can hold personal details). */
    public function speak(Request $request, Speech $speech): Response|JsonResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:1500'], 'locale' => ['sometimes', 'string', 'in:en,af,zu,xh']]);
        $this->guard($request);
        $lang = $data['locale'] ?? 'en';
        if (! $speech->configured($lang)) {
            return response()->json(['message' => 'Reading aloud is not set up for this language.'], 422);
        }
        [$provider, $voice, $code] = $speech->voiceFor($lang);
        try {
            $audio = $speech->provider($provider)->speak($data['text'], $voice, $code);
        } catch (SpeechFailed $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        return response($audio, 200, ['Content-Type' => 'audio/mpeg', 'Cache-Control' => 'no-store']);
    }

    private function guard(Request $request): void
    {
        abort_unless($this->enabled($request), 403, 'Ask is switched off for your academy.');
    }

    private function enabled(Request $request): bool
    {
        return ! ($request->attributes->get('support_session') instanceof SupportSession) && Assistant::enabledFor($this->context->tenant());
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    /** @return list<string> */
    private function permissions(User $user): array
    {
        return $user->permissions();
    }
}
