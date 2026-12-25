<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learn;

use App\Attendance\PracticalReplies;
use App\Documents\SigningEvidence;
use App\Http\Controllers\Controller;
use App\Models\PracticalPhoto;
use App\Models\PracticalRecord;
use App\Models\PracticalReply;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** PE-1b: the learner's practical work from class, its photos, and their replies. */
final class PracticalLogController extends Controller
{
    public function __construct(private readonly PracticalReplies $replies) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => PracticalReplies::log($this->user($request)), 'practice' => PracticalReplies::practice($this->user($request))])->header('Cache-Control', 'no-store');
    }

    public function reply(Request $request, PracticalRecord $record): JsonResponse
    {
        $this->owns($request, $record);
        $data = $request->validate(['body' => ['required', 'string', 'max:1000'], 'not_right' => ['nullable', 'boolean'], 'photo' => ['nullable', 'file'], 'client_id' => ['nullable', 'uuid'], ...SigningEvidence::rules()]);
        $reply = $this->replies->reply($record, 'learner', $this->user($request), $data, $request->file('photo'), $request);

        return response()->json(['data' => PracticalReplies::out($reply)], 201);
    }

    /** A photo of the learner's own record (a group photo shows everyone in it, as in class). */
    public function photo(Request $request, PracticalPhoto $photo): Response
    {
        $mine = $photo->records()->whereIn('practical_records.enrolment_id', PracticalReplies::enrolmentsOf($this->user($request)))->where('practical_records.status', '!=', 'withdrawn')->exists();
        if (! $mine) {
            throw new NotFoundHttpException;
        }

        return self::file($photo->path);
    }

    public function replyPhoto(Request $request, PracticalReply $reply): Response
    {
        $this->owns($request, PracticalRecord::query()->findOrFail($reply->practical_record_id));
        abort_if($reply->photo_path === null, 404);

        return self::file($reply->photo_path);
    }

    public static function file(string $path): Response
    {
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response((string) Storage::disk('local')->get($path), 200, [
            'Content-Type' => str_ends_with($path, '.webp') ? 'image/webp' : 'image/jpeg', 'Cache-Control' => 'private, max-age=600', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function owns(Request $request, PracticalRecord $record): void
    {
        if (! PracticalReplies::learnerOwns($this->user($request), $record) || $record->status === 'withdrawn') {
            throw new NotFoundHttpException;
        }
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
