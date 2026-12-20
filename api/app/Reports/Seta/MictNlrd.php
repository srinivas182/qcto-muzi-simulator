<?php

declare(strict_types=1);

namespace App\Reports\Seta;

use App\Audit\AuditLogger;
use App\Learners\IdNumbers;
use App\Models\AssessmentDecision;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Moderation;
use App\Models\Programme;
use App\Models\Project;
use App\Models\QualificationRef;
use App\Models\Tenant;
use App\Models\User;
use App\Qcto\QctoCodes;
use App\Qcto\QctoDetails;
use App\Qcto\QctoRegister;
use App\Verification\VerificationDocuments;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * SF-4a-3: MICT SETA's NLRD bulk-upload sheet for a class, in the 38 columns of MICT_Bulk_Upload-NLRD_Submission.xlsx
 * (headers kept exactly as MICT wrote them, spelling included, because the upload matches on them).
 * Codes are the SAQA/QCTO values the learner's QCTO details already hold; registration numbers come from Verification documents. missing() lists, per learner, the
 * columns still empty that MICT needs, by MICT's own column names, so the academy fixes them before uploading.
 */
final class MictNlrd
{
    public const COLUMNS = ['NO', 'SURNAME', 'NAME', 'MIDDLE NAME', 'ID NO', 'DATE OF BIRTH', 'ID TYPE', 'TITTLE', 'GENDER', 'NATIONALITY',
        'HOME LANGUAGE', 'CITIZIENSHIP', 'SOCIO-ECONOMIC STATUS', 'DISABILITY STATUS', 'TELEPHONE NUMBER', 'CELLPHONE NUMBER', 'FAX NUMBER',
        'E-MAIL ADDRESS', 'DATE OF ENROLLMENT', 'END DATE OF PROGRAM', 'QUALIFICATION ID', 'LEARNERSHIP REGISTRATIOJN NUMBER',
        'ACHIEVEMENT STATUS', 'TRAINING PROVIDER', 'ASSESSOR REGISTRATION NUMBER', 'ASSESSMENTS DATE', 'MODERATOR REGISTRATION NUMBER',
        'MODERATION DATE', 'ACHIEVEMENT DATE', 'HOME ADDRESS LINE 1', 'HOME ADDRESS LINE 2', 'HOME ADDRESS LINE3', 'PROVINCE',
        'HOME ADDRESS POSTAL CODE', 'POSTAL ADDRESS LINE 1', 'POSTAL ADDRESS LINE 2', 'POSTAL ADDRESS LINE 3', 'POSTAL CODE'];

    /** Columns MICT needs for every learner. */
    private const ALWAYS = ['SURNAME', 'NAME', 'ID NO', 'DATE OF BIRTH', 'ID TYPE', 'GENDER', 'NATIONALITY', 'HOME LANGUAGE', 'CITIZIENSHIP',
        'SOCIO-ECONOMIC STATUS', 'DISABILITY STATUS', 'CELLPHONE NUMBER', 'DATE OF ENROLLMENT', 'END DATE OF PROGRAM', 'QUALIFICATION ID',
        'TRAINING PROVIDER', 'HOME ADDRESS LINE 1', 'PROVINCE', 'HOME ADDRESS POSTAL CODE'];

    /** Extra columns once a learner is found competent. */
    private const ON_ACHIEVEMENT = ['ASSESSOR REGISTRATION NUMBER', 'ASSESSMENTS DATE', 'MODERATOR REGISTRATION NUMBER', 'MODERATION DATE', 'ACHIEVEMENT DATE'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array{learners: int, complete: int, missing: list<array{name: string, columns: list<string>}>}
     */
    public function summary(Tenant $tenant, Cohort $cohort): array
    {
        $rows = $this->rows($tenant, $cohort);
        $missing = [];
        foreach ($rows as $row) {
            if ($row['missing'] !== []) {
                $missing[] = ['name' => $row['name'], 'columns' => $row['missing']];
            }
        }

        return ['learners' => count($rows), 'complete' => count($rows) - count($missing), 'missing' => $missing];
    }

    /** The NLRD sheet (.xlsx). Gaps stay empty, as MICT's template expects; summary() names them. */
    public function sheet(Tenant $tenant, Cohort $cohort, User $actor): string
    {
        $rows = $this->rows($tenant, $cohort);
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Sheet1');
        $sheet->fromArray(self::COLUMNS, null, 'A1');
        $dates = ['DATE OF BIRTH', 'DATE OF ENROLLMENT', 'END DATE OF PROGRAM', 'ASSESSMENTS DATE', 'MODERATION DATE', 'ACHIEVEMENT DATE'];
        foreach ($rows as $i => $row) {
            $r = $i + 2;
            $sheet->setCellValue([1, $r], $i + 1);
            foreach (self::COLUMNS as $c => $col) {
                $value = $row['values'][$col] ?? null;
                if ($c === 0 || $value === null || $value === '') {
                    continue;
                }
                if (in_array($col, $dates, true)) {
                    $sheet->setCellValue([$c + 1, $r], ExcelDate::PHPToExcel($value));
                    $sheet->getStyle([$c + 1, $r])->getNumberFormat()->setFormatCode('yyyy/mm/dd');
                } else {
                    $sheet->setCellValueExplicit([$c + 1, $r], $value, DataType::TYPE_STRING); // IDs and phone numbers keep leading zeros
                }
            }
        }
        foreach (self::COLUMNS as $c => $col) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($c + 1))->setWidth(max(10, min(28, strlen($col) + 2)));
        }
        $sheet->freezePane('B2');
        $sheet->getStyle('1:1')->getFont()->setBold(true);
        $this->audit->record('seta.mict_nlrd_exported', $cohort, null, ['learners' => count($rows)], $actor);

        $file = tempnam(sys_get_temp_dir(), 'nlrd');
        (new Xlsx($book))->save($file);
        $bytes = (string) file_get_contents($file);
        @unlink($file);

        return $bytes;
    }

    /**
     * One entry per learner on the class (withdrawn and no-shows left out), sorted by surname.
     *
     * @return list<array{name: string, values: array<string, string|null>, missing: list<string>}>
     */
    public function rows(Tenant $tenant, Cohort $cohort): array
    {
        $enrolments = Enrolment::query()->with('learner')->where('cohort_id', $cohort->id)
            ->whereNotIn('status', [Enrolment::WITHDRAWN, Enrolment::NO_SHOW])->get()
            ->sortBy(fn (Enrolment $e) => mb_strtolower($e->learner->surname.' '.$e->learner->first_names))->values();
        $ids = $enrolments->pluck('id')->all();
        // latest decision and latest agreed moderation per learner (keyBy keeps the last)
        $assessed = AssessmentDecision::query()->whereIn('enrolment_id', $ids)->whereNull('withdrawn_at')->orderBy('declared_at')->get()->keyBy('enrolment_id');
        $moderated = Moderation::query()->whereIn('enrolment_id', $ids)->where('status', 'agreed')->whereNotNull('decided_at')->orderBy('decided_at')->get()->keyBy('enrolment_id');
        $classModeration = $moderated->last(); // learners outside the moderation sample take the class's moderation
        // SF-4a-1: the assessor's and moderator's MICT registration numbers, from Verification documents
        $assessorNo = VerificationDocuments::numbers($assessed->pluck('assessor_id')->filter()->values()->all(), 'assessor');
        $moderatorNo = VerificationDocuments::numbers($moderated->pluck('moderator_id')->filter()->values()->all(), 'moderator');
        $project = $cohort->project_id !== null ? Project::query()->find($cohort->project_id) : null;
        $learnership = $project?->type === 'learnership';
        $qualification = $this->qualificationId($cohort);
        $provider = $tenant->legal_name !== null && $tenant->legal_name !== '' ? $tenant->legal_name : $tenant->name;

        $out = [];
        foreach ($enrolments as $e) {
            $l = $e->learner;
            QctoDetails::defaults($l);
            $sa = $l->id_type === 'sa_id';
            $home = $l->home_address ?? [];
            $postal = $l->postal_address ?? $home;
            $competent = filled($e->sor_number);
            $decision = $assessed->get($e->id);
            $moderation = $moderated->get($e->id) ?? $classModeration;
            $values = [
                'SURNAME' => $l->surname, 'NAME' => $l->first_names, 'MIDDLE NAME' => $l->middle_name,
                'ID NO' => IdNumbers::reveal($l->id_number_encrypted), 'DATE OF BIRTH' => $this->ymd($l->date_of_birth),
                'ID TYPE' => $sa ? '533' : ($l->alt_id_type ?? '527'), 'TITTLE' => $l->title,
                'GENDER' => match ($l->gender) {
                    'male' => 'M', 'female' => 'F', default => null
                },
                'NATIONALITY' => $l->nationality_code, 'HOME LANGUAGE' => QctoCodes::LANGUAGE[$l->home_language ?? ''] ?? null,
                'CITIZIENSHIP' => $l->citizen_status, 'SOCIO-ECONOMIC STATUS' => $l->socioeconomic_code,
                'DISABILITY STATUS' => $l->disability_encrypted['status'] ?? null,
                'CELLPHONE NUMBER' => QctoRegister::localPhone($l->phone), 'E-MAIL ADDRESS' => $l->email,
                'DATE OF ENROLLMENT' => $this->ymd($e->started_at ?? $e->seat_taken_at), 'END DATE OF PROGRAM' => $this->ymd($cohort->ends_on),
                'QUALIFICATION ID' => $qualification, 'LEARNERSHIP REGISTRATIOJN NUMBER' => $learnership ? $project->contract_number : null,
                'ACHIEVEMENT STATUS' => $competent ? 'Competent' : ($e->status === Enrolment::COMPLETED ? 'Not yet competent' : 'Enrolled'),
                'TRAINING PROVIDER' => $provider,
                'ASSESSOR REGISTRATION NUMBER' => $decision !== null ? ($assessorNo[$decision->assessor_id] ?? null) : null, 'ASSESSMENTS DATE' => $this->ymd($decision?->declared_at),
                'MODERATOR REGISTRATION NUMBER' => $moderation?->moderator_id !== null ? ($moderatorNo[$moderation->moderator_id] ?? null) : null, 'MODERATION DATE' => $this->ymd($moderation?->decided_at),
                'ACHIEVEMENT DATE' => $competent ? $this->ymd($e->sor_issued_on) : null,
                'HOME ADDRESS LINE 1' => $home['line1'] ?? null, 'HOME ADDRESS LINE 2' => $home['line2'] ?? null, 'HOME ADDRESS LINE3' => $home['line3'] ?? null,
                'PROVINCE' => $l->province_code, 'HOME ADDRESS POSTAL CODE' => $home['postal_code'] ?? null,
                'POSTAL ADDRESS LINE 1' => $postal['line1'] ?? null, 'POSTAL ADDRESS LINE 2' => $postal['line2'] ?? null,
                'POSTAL ADDRESS LINE 3' => $postal['line3'] ?? null, 'POSTAL CODE' => $postal['postal_code'] ?? null,
            ];
            $needed = array_merge(self::ALWAYS, $learnership ? ['LEARNERSHIP REGISTRATIOJN NUMBER'] : [], $competent ? self::ON_ACHIEVEMENT : []);
            $missing = array_values(array_filter($needed, fn (string $col) => ($values[$col] ?? null) === null || $values[$col] === ''));
            $out[] = ['name' => $l->fullName(), 'values' => $values, 'missing' => $missing];
        }

        return $out;
    }

    /** MICT's legacy route registers the legacy SAQA qualification; otherwise the class's QCTO qualification. */
    private function qualificationId(Cohort $cohort): ?string
    {
        $programme = Programme::query()->find($cohort->programme_id);
        if ($programme?->route === 'legacy') {
            $legacy = QualificationRef::query()->where('programme_version_id', $cohort->programme_version_id)->where('kind', 'legacy')
                ->orderBy('position')->value('saqa_id');
            if (is_string($legacy) && $legacy !== '') {
                return $legacy;
            }
        }

        return $cohort->qcto_qualification_id;
    }

    private function ymd(CarbonInterface|string|null $d): ?string
    {
        return $d === null ? null : Carbon::parse($d)->format('Y-m-d');
    }
}
