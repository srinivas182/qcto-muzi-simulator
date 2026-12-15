<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learn;

use App\Http\Controllers\Controller;
use App\Learning\CourseAssessments;
use App\Learning\LearnContent;
use App\Models\CourseAssessment;
use App\Models\Enrolment;
use App\Models\Learner;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * U2-2: the learner's mid-course and final assessments (fresh paper per attempt, timed, Part A and Part B).
 */
final class CourseAssessmentController extends Controller
{
    public function __construct(private readonly CourseAssessments $assessments) {}

    public function index(Request $request, Enrolment $enrolment): JsonResponse
    {
        $this->own($request, $enrolment);

        return response()->json(['data' => $this->assessments->overview($enrolment)])->header('Cache-Control', 'private, no-store');
    }

    public function start(Request $request, Enrolment $enrolment, string $stage): JsonResponse
    {
        $user = $this->own($request, $enrolment);
        $a = $this->assessments->start($enrolment, $stage, $user);

        return response()->json(['data' => $this->assessments->paper($a, LearnContent::locale($request->query('locale')))], 201)->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, Enrolment $enrolment, CourseAssessment $assessment): JsonResponse
    {
        $this->own($request, $enrolment, $assessment);

        return response()->json(['data' => $this->assessments->paper($assessment, LearnContent::locale($request->query('locale')))])->header('Cache-Control', 'private, no-store');
    }

    public function submit(Request $request, Enrolment $enrolment, CourseAssessment $assessment): JsonResponse
    {
        $user = $this->own($request, $enrolment, $assessment);
        $data = $request->validate([
            'answers' => ['present', 'array', 'max:60'],
            'answers.*.key' => ['required', 'string', 'max:90'],
            'answers.*.choice' => ['required', 'integer', 'between:0,9'],
        ]);
        $a = $this->assessments->submitA($assessment, array_values($data['answers']), $user);

        return response()->json(['data' => $this->assessments->paper($a, LearnContent::locale($request->query('locale')))]);
    }

    private function own(Request $request, Enrolment $enrolment, ?CourseAssessment $assessment = null): User
    {
        /** @var User $user */
        $user = $request->user();
        if (! Learner::query()->whereKey($enrolment->learner_id)->where('user_id', $user->id)->exists()
            || ($assessment !== null && $assessment->enrolment_id !== $enrolment->id)) {
            throw new NotFoundHttpException;
        }

        return $user;
    }
}
