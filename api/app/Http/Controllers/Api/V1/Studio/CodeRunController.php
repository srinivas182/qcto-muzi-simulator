<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Studio;

use App\CodeRun\CodeRunner;
use App\CodeRun\PracticeJobs;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\PracticeJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** P2c: HQ authors run a draft coding job's code and checks on the runner ("Check this job" for C++). */
final class CodeRunController extends Controller
{
    public function author(Request $request, CodeRunner $runner): JsonResponse
    {
        $data = $request->validate([
            'language' => ['required', 'in:'.implode(',', CodeRunner::LANGUAGES)], 'code' => ['present', 'string', 'max:20000'],
            'tests' => ['present', 'array', 'max:40'], 'tests.*.name' => ['nullable', 'string', 'max:120'], 'tests.*.call' => ['required', 'string', 'max:400'], 'tests.*.expect' => ['nullable'],
        ]);
        $tests = array_map(fn (array $t) => ['name' => (string) ($t['name'] ?? $t['call']), 'call' => (string) $t['call'], 'expect' => $t['expect'] ?? null], $data['tests']);
        try {
            return response()->json(['data' => $runner->run($data['language'], (string) $data['code'], $tests)]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }
    }

    /** P2d-2: AI suggests new-data sets; the runner keeps only the calls the solution answers and sets their values. */
    public function suggestData(Request $request, PracticeJobs $jobs): JsonResponse
    {
        $data = $request->validate([
            'language' => ['required', 'in:'.implode(',', CodeRunner::LANGUAGES)], 'task' => ['required', 'string', 'max:400'], 'solution' => ['required', 'string', 'max:8000'],
            'calls' => ['required', 'array', 'min:1', 'max:12'], 'calls.*' => ['string', 'max:400'], 'sets' => ['sometimes', 'integer', 'min:1', 'max:8'],
        ]);
        if (! $jobs->available()) {
            return response()->json(['message' => 'Add the AI key in HQ Integrations to suggest data with AI.'], 503);
        }
        try {
            $sets = $jobs->suggestData($data['language'], $data['task'], $data['solution'], array_values($data['calls']), (int) ($data['sets'] ?? 4));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        return response()->json(['data' => ['sets' => $sets]]);
    }

    /** P2d-2: the AI practice jobs made from a coding job, for HQ to see and retire. Counts only: no learner data. */
    public function practiceJobs(Activity $activity): JsonResponse
    {
        $list = PracticeJob::query()->where('activity_id', $activity->id)->latest()->limit(100)->get()->map(fn (PracticeJob $j) => [
            'id' => $j->id, 'title' => (string) ($j->content['workbench']['task']['title'] ?? ''), 'mode' => (string) ($j->content['workbench']['mode'] ?? ''),
            'targets' => $j->targets, 'served' => $j->served, 'current' => $j->content_version === $activity->content_version,
            'created_at' => $j->created_at?->toIso8601String(), 'retired_at' => $j->retired_at?->toIso8601String(),
        ]);

        return response()->json(['data' => $list]);
    }

    public function retirePracticeJob(PracticeJob $job): JsonResponse
    {
        $job->retired_at === null && $job->update(['retired_at' => now()]);

        return response()->json(['data' => ['id' => $job->id, 'retired_at' => $job->retired_at?->toIso8601String()]]);
    }
}
