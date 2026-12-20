<?php

declare(strict_types=1);

namespace App\Reports\Seta;

use App\Apply\ApplyId;
use App\Audit\AuditLogger;
use App\Models\Cohort;
use App\Models\PractitionerRegistration;
use App\Models\Tenant;
use App\Models\User;
use App\Qcto\WorkingDays;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * SF-4a-5: MICT SETA's exit verification pack for a class: the ten documents MICT's email asks for, each ready or
 * missing with what to do, the deadline (10 working days from the day the email arrived), and one ZIP of everything
 * ready, named and numbered as MICT lists them, to upload to MICT's link.
 */
final class MictPack
{
    public const DUE_WORKING_DAYS = 10;

    /** MICT's list, in its order. */
    public const ITEMS = ['verification_report', 'accreditation_letter', 'assessor_registration', 'moderator_registration', 'assessor_sla',
        'moderator_sla', 'assessment_report', 'moderation_report', 'sor_or_transcript', 'nlrd'];

    public function __construct(
        private readonly MictSheets $sheets,
        private readonly MictNlrd $nlrd,
        private readonly MictVerificationReport $report,
        private readonly ExitReports $exitReports,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{items: list<array{key: string, ready: bool, why: string|null, detail: array<string, mixed>}>, ready: int, total: int,
     *   requested_on: string|null, due_on: string|null, days_left: int|null}
     */
    public function state(Tenant $tenant, Cohort $cohort): array
    {
        $report = $this->report->summary($cohort);
        $exit = $this->exitReports->summary($cohort);
        $sheets = $this->sheets->summary($tenant, $cohort);
        $nlrd = $this->nlrd->summary($tenant, $cohort);
        $people = fn (string $role) => $role === 'assessor' ? $report['assessors'] : $report['moderators'];
        $regs = fn (string $role) => PractitionerRegistration::query()->where(['role' => $role, 'seta' => 'MICT'])->get()->keyBy('user_id');

        $items = [];
        $add = function (string $key, bool $ready, ?string $why, array $detail = []) use (&$items): void {
            $items[] = ['key' => $key, 'ready' => $ready, 'why' => $ready ? null : $why, 'detail' => $detail];
        };
        $add('verification_report', $report['learners'] > 0 && filled($tenant->accreditation_number), $report['learners'] === 0 ? 'no_learners' : 'no_accreditation',
            ['learners' => $report['learners'], 'sample' => $report['sample']]);
        $add('accreditation_letter', $tenant->accreditation_letter_path !== null, 'upload_on_verification_documents');
        foreach (['assessor', 'moderator'] as $role) {
            $list = $people($role);
            $byUser = $this->ids($cohort, $role);
            $r = $regs($role);
            $missingReg = collect($byUser)->filter(function (string $id) use ($r): bool {
                $reg = $r->get($id);

                return ! $reg instanceof PractitionerRegistration || blank($reg->registration_number) || $reg->letter_path === null;
            })->count();
            $add("{$role}_registration", $list !== [] && $missingReg === 0, $list === [] ? "no_{$role}" : 'upload_on_verification_documents', ['people' => count($list), 'missing' => $missingReg]);
        }
        foreach (['assessor', 'moderator'] as $role) {
            $byUser = $this->ids($cohort, $role);
            $r = $regs($role);
            $missingSla = collect($byUser)->filter(fn (string $id) => ! $r->get($id) instanceof PractitionerRegistration || $r->get($id)->sla_path === null)->count();
            $add("{$role}_sla", $byUser !== [] && $missingSla === 0, $byUser === [] ? "no_{$role}" : 'upload_on_verification_documents', ['people' => count($byUser), 'missing' => $missingSla]);
        }
        $add('assessment_report', $exit['competent'] + $exit['not_yet'] > 0, 'no_decisions', ['competent' => $exit['competent'], 'not_yet' => $exit['not_yet'], 'in_progress' => $exit['in_progress']]);
        $add('moderation_report', $exit['sample_met'] && $exit['open'] === 0, $exit['moderated'] === 0 ? 'no_moderation' : ($exit['open'] > 0 ? 'moderation_open' : 'sample_not_met'),
            ['moderated' => $exit['moderated'], 'open' => $exit['open']]);
        $add('sor_or_transcript', array_diff($sheets['problems'], ['too_many_for_transcript']) === [], $sheets['problems'][0] ?? null, ['included' => $sheets['included'], 'problems' => $sheets['problems']]);
        $add('nlrd', $nlrd['learners'] > 0 && $nlrd['missing'] === [], $nlrd['learners'] === 0 ? 'no_learners' : 'nlrd_missing', ['learners' => $nlrd['learners'], 'missing' => count($nlrd['missing'])]);

        $requested = $cohort->seta_pack_requested_on;
        $due = $requested !== null ? WorkingDays::add(Carbon::parse($requested), self::DUE_WORKING_DAYS) : null;
        $today = now()->timezone((string) config('app.display_timezone', 'Africa/Johannesburg'))->startOfDay();

        return ['items' => $items, 'ready' => count(array_filter($items, fn (array $i) => $i['ready'])), 'total' => count($items),
            'requested_on' => $requested?->toDateString(), 'due_on' => $due?->toDateString(),
            'days_left' => $due !== null ? WorkingDays::between(Carbon::parse($today->toDateString()), $due) : null];
    }

    public function setRequested(Cohort $cohort, ?string $date, User $actor): void
    {
        $before = $cohort->seta_pack_requested_on?->toDateString();
        $cohort->forceFill(['seta_pack_requested_on' => $date])->save();
        $this->audit->record('seta.mict_pack_requested_on', $cohort, ['before' => $before, 'after' => $date], [], $actor);
    }

    /** A ZIP of every item that can be produced now, numbered as MICT lists them; a README names what is still missing. */
    public function zip(Tenant $tenant, Cohort $cohort, User $actor): string
    {
        $state = $this->state($tenant, $cohort);
        $path = (string) tempnam(sys_get_temp_dir(), 'pack');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the pack');
        }
        $missing = [];
        $added = 0;
        $put = function (int $n, string $name, string $bytes) use ($zip, &$added): void {
            $zip->addFromString(sprintf('%02d %s', $n, $name), $bytes);
            $added++;
        };
        $ready = collect($state['items'])->keyBy('key');
        $slug = Str::slug($cohort->name);

        if ($ready['verification_report']['detail']['learners'] > 0) {
            $put(1, "Verification report - {$slug}.docx", $this->report->docx($tenant, $cohort, $actor));
        }
        if ($tenant->accreditation_letter_path !== null && Storage::disk('local')->exists($tenant->accreditation_letter_path)) {
            $f = ApplyId::open($tenant->accreditation_letter_path);
            $put(2, 'SDP accreditation letter.'.$this->ext($f['mime']), $f['data']);
        }
        foreach ([['assessor', 'letter_path', 3, 'registration'], ['moderator', 'letter_path', 4, 'registration'], ['assessor', 'sla_path', 5, 'SLA'], ['moderator', 'sla_path', 6, 'SLA']] as [$role, $col, $n, $label]) {
            $ids = $this->ids($cohort, $role);
            $regs = PractitionerRegistration::query()->whereIn('user_id', $ids)->where(['role' => $role, 'seta' => 'MICT'])->get();
            $names = User::query()->whereIn('id', $ids)->pluck('name', 'id');
            foreach ($regs as $r) {
                $file = $r->{$col};
                if (is_string($file) && Storage::disk('local')->exists($file)) {
                    $f = ApplyId::open($file);
                    $put($n, ucfirst($role).' '.$label.' - '.Str::slug((string) ($names[$r->user_id] ?? $r->user_id)).'.'.$this->ext($f['mime']), $f['data']);
                }
            }
        }
        if ($ready['assessment_report']['ready'] || $ready['assessment_report']['detail']['in_progress'] > 0) {
            $put(7, "Assessment report - {$slug}.pdf", $this->exitReports->assessmentPdf($tenant, $cohort, $actor));
        }
        if ($ready['moderation_report']['detail']['moderated'] > 0) {
            $put(8, "Internal moderation report - {$slug}.pdf", $this->exitReports->moderationPdf($tenant, $cohort, $actor));
        }
        if ($ready['sor_or_transcript']['ready']) {
            $put(9, "SoR spreadsheet - {$slug}.xlsx", $this->sheets->sor($tenant, $cohort, $actor));
            if (! in_array('too_many_for_transcript', $ready['sor_or_transcript']['detail']['problems'], true)) {
                $put(9, "Transcript spreadsheet - {$slug}.xlsx", $this->sheets->transcript($tenant, $cohort, $actor));
            }
        }
        if ($ready['nlrd']['detail']['learners'] > 0) {
            $put(10, "MICT bulk upload NLRD - {$slug}.xlsx", $this->nlrd->sheet($tenant, $cohort, $actor));
        }
        foreach ($state['items'] as $i => $item) {
            if (! $item['ready']) {
                $missing[] = sprintf('%02d %s: %s', $i + 1, self::LABELS[$item['key']], self::WHY[$item['why'] ?? ''] ?? 'not ready yet');
            }
        }
        $zip->addFromString('00 README.txt', implode("\r\n", array_merge(
            ["MICT SETA exit verification pack: {$cohort->name}", 'Prepared '.now()->timezone((string) config('app.display_timezone', 'Africa/Johannesburg'))->format('Y/m/d H:i'),
                $state['due_on'] !== null ? 'Due at MICT by '.$state['due_on'].' (10 working days from the request).' : '', '',
                "{$state['ready']} of {$state['total']} items ready."],
            $missing === [] ? [] : ['', 'Still to complete:', ...$missing],
            ['', 'Contains personal information (ID numbers): upload it only to MICT\'s link and delete local copies afterwards (POPIA).',
                'Developed and Maintained by Mayura Consultancy Services (https://www.mayuraconsultancy.com)'],
        )));
        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);
        $this->audit->record('seta.mict_pack_downloaded', $cohort, null, ['files' => $added, 'ready' => $state['ready']], $actor);

        return $bytes;
    }

    /** Printed names for the README (the web shows its own translations). */
    public const LABELS = [
        'verification_report' => 'Verification report (provider details and learner sample)', 'accreditation_letter' => 'SDP accreditation letter',
        'assessor_registration' => 'Assessor MICT registration', 'moderator_registration' => 'Moderator MICT registration',
        'assessor_sla' => 'SLA of the assessor', 'moderator_sla' => 'SLA of the moderator', 'assessment_report' => 'Assessment report',
        'moderation_report' => 'Moderation report', 'sor_or_transcript' => 'SoR or transcript spreadsheet', 'nlrd' => 'MICT bulk upload: NLRD submission',
    ];

    private const WHY = [
        'no_learners' => 'no learners on the class', 'no_accreditation' => 'add the accreditation number', 'upload_on_verification_documents' => 'upload it on Verification documents',
        'no_assessor' => 'no assessor decisions yet', 'no_moderator' => 'no moderation decided yet', 'no_decisions' => 'no assessment decisions yet',
        'no_moderation' => 'no internal moderation yet', 'moderation_open' => 'moderation still open', 'sample_not_met' => 'the 25% sample is not met',
        'no_unit_standards' => 'HQ has not listed the unit standards', 'unit_standards_incomplete' => 'HQ completes a unit standard\'s level or credits', 'no_sor_issued' => 'no Statement of Results issued yet', 'nlrd_missing' => 'learner details missing (see the class)',
    ];

    /** @return list<string> the users who assessed or moderated on this class */
    private function ids(Cohort $cohort, string $role): array
    {
        $summary = $this->report->peopleIds($cohort);

        return $role === 'assessor' ? $summary['assessors'] : $summary['moderators'];
    }

    private function ext(string $mime): string
    {
        return match ($mime) {
            'application/pdf' => 'pdf', 'image/png' => 'png', default => 'jpg'
        };
    }
}
