<?php

declare(strict_types=1);

namespace App\CodeRun;

use App\Models\Activity;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * P2c: asks the code runner (runner/run.py, its own container with no network and no secrets) to run code against
 * checks. Only the code and the checks are sent: never a learner's name or any other data.
 */
final class CodeRunner
{
    public const LANGUAGES = ['cpp', 'python', 'javascript'];

    public function configured(): bool
    {
        return (string) config('services.runner.token') !== '';
    }

    /**
     * @param  list<array{name: string, call: string, expect: mixed}>  $tests
     * @return array{results: list<array{name: string, ok: bool, got: string, expected: string}>, logs: list<string>, error: string|null, timedOut: bool}
     */
    public function run(string $language, string $code, array $tests): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('The code runner is not set up on this server.');
        }
        try {
            $r = Http::timeout(60)->withHeaders(['X-Runner-Token' => (string) config('services.runner.token')])
                ->post(rtrim((string) config('services.runner.url'), '/').'/run', ['language' => $language, 'code' => $code, 'tests' => $tests]);
        } catch (ConnectionException) {
            throw new RuntimeException('The code runner is not answering. Try again in a moment.');
        }
        if (! $r->successful() || ! is_array($r->json('results'))) {
            throw new RuntimeException('The code runner could not run this code.');
        }
        /** @var array{results: list<array{name: string, ok: bool, got: string, expected: string}>, logs: list<string>, error: string|null, timedOut: bool} */
        $out = ['results' => array_values((array) $r->json('results')), 'logs' => array_values((array) $r->json('logs', [])), 'error' => $r->json('error'), 'timedOut' => (bool) $r->json('timedOut')];

        return $out;
    }

    /**
     * The checks of a coding job as the server knows them, so a client cannot choose its own: the visible ones (or a
     * new-data set's first three), all of them (with the hidden ones), or the preview's call.
     *
     * @param  array<string, mixed>  $content  the published scenario
     * @return list<array{name: string, call: string, expect: mixed}>
     */
    public static function checks(array $content, string $which, int $set): array
    {
        $wb = (array) ($content['workbench'] ?? []);
        if ($which === 'preview') {
            return isset($wb['preview']['call']) ? [['name' => 'preview', 'call' => (string) $wb['preview']['call'], 'expect' => null]] : [];
        }
        $fresh = (array) ($wb['fresh'] ?? []);
        [$visible, $hidden] = $set >= 0 && isset($fresh[$set])
            ? [array_slice((array) $fresh[$set], 0, 3), array_slice((array) $fresh[$set], 3)]
            : [(array) ($wb['tests'] ?? []), (array) ($wb['hidden'] ?? [])];

        return array_values($which === 'all' ? [...$visible, ...$hidden] : $visible);
    }

    /**
     * Runs a learner's code for a published coding job, with the job's own checks.
     *
     * @return array{results: list<array{name: string, ok: bool, got: string, expected: string}>, logs: list<string>, error: string|null, timedOut: bool}
     */
    public function forJob(Activity $a, string $code, string $which, int $set): array
    {
        $content = (array) ($a->content ?? []);
        $language = (string) ($content['workbench']['language'] ?? '');
        if (! in_array($language, self::LANGUAGES, true)) {
            throw new RuntimeException('This simulator has no code to run.');
        }

        return $this->run($language, $code, self::checks($content, $which, $set));
    }

    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return ['code' => ['present', 'string', 'max:20000'], 'which' => ['required', 'in:visible,all,preview'], 'set' => ['sometimes', 'integer', 'min:-1', 'max:7']];
    }
}
