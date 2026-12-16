<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Learning\CourseAssessments;
use App\Models\Cohort;
use App\Models\CourseAssessment;
use App\Models\Enrolment;
use App\Models\User;
use App\Reports\AttemptReports;
use App\Reports\ProviderReports;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * U3-2: every simulator try and every assessment attempt of a learner, the consolidated mark, and the class marks
 * book; each as a table on screen and a CSV that opens in Excel (exports audited).
 */
final class AttemptReportController extends Controller
{
    public function __construct(private readonly AttemptReports $reports, private readonly AuditLogger $audit) {}

    public function learner(Enrolment $enrolment): JsonResponse
    {
        return response()->json(['data' => $this->reports->learner($enrolment)])->header('Cache-Control', 'private, no-store');
    }

    /** U5-4a (preview T3): one mid-course or final attempt: every question, the answer, right or not, by topic, and the jobs. */
    public function paper(Enrolment $enrolment, CourseAssessment $assessment, CourseAssessments $assessments): JsonResponse
    {
        abort_unless($assessment->enrolment_id === $enrolment->id, 404);

        return response()->json(['data' => $assessments->staffPaper($assessment)])->header('Cache-Control', 'private, no-store');
    }

    public function learnerCsv(Request $request, Enrolment $enrolment): Response
    {
        $r = $this->reports->learner($enrolment);
        $rows = array_map(fn (array $t) => [
            'date' => $t['at'], 'simulator' => $t['title'], 'skill' => $t['family'], 'level' => $t['level'], 'topic' => $t['unit'], 'mode' => $t['mode'] === 'job' ? 'real job' : 'practice',
            'minutes' => round($t['seconds'] / 60, 1), 'limit_minutes' => $t['limit_seconds'] ? (int) ($t['limit_seconds'] / 60) : '', 'ran_out_of_time' => $t['timed_out'] ? 'yes' : 'no',
            'left_screen' => $t['away'], 'score' => $t['score'], 'passed' => $t['passed'] ? 'yes' : 'no',
            'criteria_right_first_time' => implode('; ', array_map(fn (array $c) => "{$c['outcome']} {$c['right']}/{$c['total']}", $t['criteria'])),
        ], $r['simulators']);
        foreach ($r['assessments'] as $a) {
            $rows[] = ['date' => $a['started_at'], 'simulator' => ($a['stage'] === 'mid' ? 'Mid-course assessment' : 'Final assessment').' attempt '.$a['attempt'], 'skill' => '', 'level' => '', 'topic' => '',
                'mode' => 'assessment', 'minutes' => $a['minutes_taken'] ?? '', 'limit_minutes' => '', 'ran_out_of_time' => '', 'left_screen' => '', 'score' => $a['score'], 'passed' => $a['passed'] ? 'yes' : 'no',
                'criteria_right_first_time' => 'Part A '.($a['part_a']['score'] ?? 0).'%; Part B '.($a['part_b']['score'] ?? 0).'%; '.implode('; ', array_map(fn (array $u) => "unit {$u['unit']} {$u['right']}/{$u['asked']}", $a['part_a']['units']))];
        }
        $this->audit->record('reports.exported', $enrolment, null, ['table' => 'learner_attempts'], $this->actor($request));

        return $this->csv(ProviderReports::csv($rows), 'attempts-'.Str::slug((string) $enrolment->learner->fullName()).'.csv');
    }

    public function cohort(Cohort $cohort): JsonResponse
    {
        return response()->json(['data' => $this->reports->cohort($cohort)])->header('Cache-Control', 'private, no-store');
    }

    /** U5-4b (preview T4): the class consolidated marks over a date range, with the hardest real jobs. */
    public function consolidated(Request $request, Cohort $cohort): JsonResponse
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $from = isset($data['from']) ? CarbonImmutable::parse((string) $data['from'])->startOfDay() : null;
        $to = isset($data['to']) ? CarbonImmutable::parse((string) $data['to'])->endOfDay() : null;

        return response()->json(['data' => $this->reports->consolidatedClass($cohort, $from, $to) + ['class' => ['id' => $cohort->id, 'name' => $cohort->name]]])->header('Cache-Control', 'private, no-store');
    }

    public function cohortCsv(Request $request, Cohort $cohort): Response
    {
        $rows = array_map(fn (array $r) => [
            'learner' => $r['name'], 'consolidated_mark' => $r['consolidated'], 'topics_passed' => "{$r['topics_passed']} of {$r['topics']}",
            'practice_tries' => $r['practice_tries'], 'real_job_tries' => $r['job_tries'], 'real_jobs_passed' => $r['jobs_passed'],
            'mid_best' => $r['mid']['best'], 'mid_tries' => $r['mid']['tries'], 'mid_passed' => $r['mid']['passed'] ? 'yes' : 'no',
            'final_best' => $r['final']['best'], 'final_tries' => $r['final']['tries'], 'final_passed' => $r['final']['passed'] ? 'yes' : 'no', 'last_active' => $r['last_active'],
        ], $this->reports->cohort($cohort));
        $this->audit->record('reports.exported', $cohort, null, ['table' => 'marks_book'], $this->actor($request));

        return $this->csv(ProviderReports::csv($rows), 'marks-'.Str::slug($cohort->name).'-'.now()->toDateString().'.csv');
    }

    private function csv(string $body, string $name): Response
    {
        return response($body, 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'private, no-store']);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
