<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learn;

use App\Http\Controllers\Controller;
use App\Speech\SpeechFailed;
use App\Speech\Transcriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * M1: a learner says a reply in a simulator in the phone app. The audio goes to the speech service once to become
 * text and is never stored (POPIA); the app then matches the words to the replies on screen. Separate from Ask, so it
 * works even when the academy has switched Ask off.
 */
final class LearnListenController extends Controller
{
    public function __invoke(Request $request, Transcriber $ears): JsonResponse
    {
        $data = $request->validate([
            'audio' => ['required', 'file', 'max:2048'],
            'locale' => ['sometimes', 'string', 'in:en,af,zu,xh'],
        ]);
        $lang = $data['locale'] ?? 'en';
        if (! $ears->configured() || ! Transcriber::supports($lang)) {
            return response()->json(['message' => 'Speaking is not available in this language yet. Tap your reply instead.'], 422);
        }
        $file = $request->file('audio');
        abort_unless($file instanceof UploadedFile, 422);
        try {
            $text = $ears->text((string) file_get_contents($file->getRealPath()), (string) ($file->getMimeType() ?: 'audio/mp4'), $lang);
        } catch (SpeechFailed $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        return response()->json(['data' => ['text' => $text]]);
    }
}
