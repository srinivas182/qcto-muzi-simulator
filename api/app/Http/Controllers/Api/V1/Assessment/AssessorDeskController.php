<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Assessment;

use App\Assessment\QueryDesk;
use App\Assessment\SendBacks;
use App\Http\Controllers\Controller;
use App\Models\AssessmentTask;
use App\Models\Enrolment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** U7-4c: send-backs to the learner or the mentor, and the redacted AI query desk. */
final class AssessorDeskController extends Controller
{
    public function days(Enrolment $enrolment, SendBacks $sendBacks): JsonResponse
    {
        $days = $sendBacks->days($enrolment);

        return response()->json(['data' => $days, 'elsewhere' => $days === [] ? $sendBacks->elsewhere($enrolment) : []])->header('Cache-Control', 'no-store');
    }

    public function sendBack(Request $request, Enrolment $enrolment, SendBacks $sendBacks): JsonResponse
    {
        $data = $request->validate([
            'to' => ['required', Rule::in(['learner', 'mentor'])], 'note' => ['required', 'string', 'max:1000'],
            'task_id' => ['nullable', 'uuid'], 'entry_ids' => ['required_if:to,mentor', 'array', 'max:60'], 'entry_ids.*' => ['uuid'],
        ]);
        $by = $this->actor($request);
        if ($data['to'] === 'learner') {
            $task = isset($data['task_id']) ? AssessmentTask::query()->whereKey($data['task_id'])->where('programme_version_id', $enrolment->programme_version_id)->firstOrFail() : null;
            $sendBacks->toLearner($enrolment, $task, (string) $data['note'], $by);

            return response()->json(['data' => ['to' => 'learner']], 201);
        }

        return response()->json(['data' => ['to' => 'mentor', 'days' => $sendBacks->toMentor($enrolment, array_values(array_map('strval', (array) $data['entry_ids'])), (string) $data['note'], $by)]], 201);
    }

    public function ask(Request $request, Enrolment $enrolment, QueryDesk $desk): JsonResponse
    {
        $data = $request->validate(['question' => ['required', 'string', 'min:5', 'max:500']]);

        return response()->json(['data' => $desk->ask($enrolment, (string) $data['question'], $this->actor($request))])->header('Cache-Control', 'no-store');
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
