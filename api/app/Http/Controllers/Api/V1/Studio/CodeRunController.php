<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Studio;

use App\CodeRun\CodeRunner;
use App\Http\Controllers\Controller;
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
}
