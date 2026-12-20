<?php

declare(strict_types=1);

namespace App\Reports\Seta;

use App\Audit\AuditLogger;
use App\Learners\IdNumbers;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\Programme;
use App\Models\Tenant;
use App\Models\User;
use App\Programmes\UnitStandards;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * SF-4a-2: MICT SETA's Statement of Results and transcript spreadsheets for a class, in MICT's own columns (read from
 * its blank templates, 20 Dec 2026), so the academy uploads them for exit verification without retyping.
 * Only learners whose Statement of Results is issued are listed; the rest are named in summary() with the reason.
 */
final class MictSheets
{
    /** MICT's SOR_Demo_template.xlsx, row 1, as MICT wrote it (spaces included). One row per learner per two unit standards. */
    public const SOR_COLUMNS = ['First Name', 'Middle Name', 'Last Name', 'ID Number', 'ID (please leave it blank)', 'SDP Name', 'Accreditation Number',
        'US 1 ID', 'US 1 Title ', 'US 1 Level ', ' US 1 Credits', 'US 2 ID', 'US 2 Title ', 'US 2 Level ', ' US 2 Credits', 'Date of Issue', 'SOR Number'];

    /** MICT's Transcript_Speadsheet.xlsx, row 1: seven learner columns, then 36 × four per unit standard. */
    public const TRANSCRIPT_LEAD = [' Last Name', 'Middle Name', 'National ID', 'Trade Name', 'Accreditation No', 'Certificates  Number', 'Date of Issue'];

    public function __construct(private readonly UnitStandards $unitStandards, private readonly AuditLogger $audit) {}

    /** @return list<string> */
    public static function transcriptColumns(): array
    {
        $cols = self::TRANSCRIPT_LEAD;
        for ($i = 1; $i <= UnitStandards::TRANSCRIPT_MAX; $i++) {
            array_push($cols, "SAQA ID {$i}", "Unit Standard Title {$i}", "Level {$i}", "Credits {$i}");
        }

        return $cols;
    }

    /**
     * What the sheets will hold, and what stops them: shown on the class before downloading.
     *
     * @return array{included: int, unit_standards: int, credits: int, problems: list<string>, not_included: list<array{name: string, reason: string}>}
     */
    public function summary(Tenant $tenant, Cohort $cohort): array
    {
        [$included, $excluded] = $this->learners($cohort);
        $us = $this->unitStandards->for($this->programme($cohort));
        $problems = [];
        if ($us === []) {
            $problems[] = 'no_unit_standards';
        }
        if (collect($us)->contains(fn (array $u) => $u['nqf_level'] === null || $u['credits'] === null)) {
            $problems[] = 'unit_standards_incomplete'; // from the curriculum, a level or credits missing: HQ completes it
        }
        if (count($us) > UnitStandards::TRANSCRIPT_MAX) {
            $problems[] = 'too_many_for_transcript';
        }
        if (blank($tenant->accreditation_number)) {
            $problems[] = 'no_accreditation';
        }
        if ($included->isEmpty()) {
            $problems[] = 'no_sor_issued';
        }

        return ['included' => $included->count(), 'unit_standards' => count($us), 'credits' => array_sum(array_column($us, 'credits')), 'problems' => $problems,
            'not_included' => $excluded->map(fn (Enrolment $e) => ['name' => $e->learner->fullName(), 'reason' => 'no_sor'])->values()->all()];
    }

    /** The Statement of Results sheet (.xlsx). */
    public function sor(Tenant $tenant, Cohort $cohort, User $actor): string
    {
        [$included] = $this->learners($cohort);
        $us = $this->unitStandards->for($this->programme($cohort));
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Sheet1');
        $sheet->fromArray(self::SOR_COLUMNS, null, 'A1');
        $r = 2;
        foreach ($included as $e) {
            $l = $e->learner;
            foreach (array_chunk($us === [] ? [null] : $us, 2) as $pair) {
                $this->text($sheet, 1, $r, $l->first_names);
                $this->text($sheet, 2, $r, $l->middle_name);
                $this->text($sheet, 3, $r, $l->surname);
                $this->text($sheet, 4, $r, IdNumbers::reveal($l->id_number_encrypted));
                $sheet->setCellValue("E{$r}", "=LEN(D{$r})"); // MICT's own length check
                $this->text($sheet, 6, $r, $this->sdpName($tenant));
                $this->text($sheet, 7, $r, $tenant->accreditation_number);
                foreach ([0, 1] as $k) {
                    $u = $pair[$k] ?? null;
                    if ($u !== null) {
                        $c = 8 + $k * 4;
                        $this->text($sheet, $c, $r, $u['saqa_id']);
                        $this->text($sheet, $c + 1, $r, $u['title']);
                        $sheet->setCellValue([$c + 2, $r], $u['nqf_level']);
                        $sheet->setCellValue([$c + 3, $r], $u['credits']);
                    }
                }
                $this->date($sheet, 16, $r, $e);
                $this->text($sheet, 17, $r, $e->sor_number);
                $r++;
            }
        }
        $this->widths($sheet, [11, 13, 12, 19, 22, 24, 21, 9, 40, 9, 11, 9, 40, 9, 11, 13, 18]);
        $this->audit->record('seta.mict_sor_exported', $cohort, null, ['learners' => $included->count(), 'rows' => $r - 2], $actor);

        return $this->write($book);
    }

    /** The transcript sheet (.xlsx): one row per learner, up to 36 unit standards. */
    public function transcript(Tenant $tenant, Cohort $cohort, User $actor): string
    {
        [$included] = $this->learners($cohort);
        $us = array_slice($this->unitStandards->for($this->programme($cohort)), 0, UnitStandards::TRANSCRIPT_MAX);
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Sheet1');
        $sheet->fromArray(self::transcriptColumns(), null, 'A1');
        $r = 2;
        foreach ($included as $e) {
            $l = $e->learner;
            $this->text($sheet, 1, $r, $l->surname);
            $this->text($sheet, 2, $r, $l->middle_name);
            $this->text($sheet, 3, $r, IdNumbers::reveal($l->id_number_encrypted));
            $this->text($sheet, 4, $r, $tenant->name);
            $this->text($sheet, 5, $r, $tenant->accreditation_number);
            $this->text($sheet, 6, $r, $e->sor_number);
            $this->date($sheet, 7, $r, $e);
            foreach ($us as $i => $u) {
                $c = 8 + $i * 4;
                $this->text($sheet, $c, $r, $u['saqa_id']);
                $this->text($sheet, $c + 1, $r, $u['title']);
                $sheet->setCellValue([$c + 2, $r], $u['nqf_level']);
                $sheet->setCellValue([$c + 3, $r], $u['credits']);
            }
            $r++;
        }
        $this->widths($sheet, [14, 13, 19, 24, 20, 18, 13]);
        $this->audit->record('seta.mict_transcript_exported', $cohort, null, ['learners' => $included->count()], $actor);

        return $this->write($book);
    }

    /** @return array{0: Collection<int, Enrolment>, 1: Collection<int, Enrolment>} included (SoR issued) and the rest */
    private function learners(Cohort $cohort): array
    {
        $all = Enrolment::query()->with('learner')->where('cohort_id', $cohort->id)->whereNotIn('status', [Enrolment::WITHDRAWN, Enrolment::NO_SHOW])->get()
            ->sortBy(fn (Enrolment $e) => mb_strtolower($e->learner->surname.' '.$e->learner->first_names))->values();

        return [$all->filter(fn (Enrolment $e) => filled($e->sor_number))->values(), $all->filter(fn (Enrolment $e) => blank($e->sor_number))->values()];
    }

    private function programme(Cohort $cohort): Programme
    {
        return Programme::query()->findOrFail($cohort->programme_id);
    }

    private function sdpName(Tenant $tenant): string
    {
        return $tenant->legal_name !== null && $tenant->legal_name !== '' ? $tenant->legal_name : $tenant->name;
    }

    private function text(Worksheet $sheet, int $col, int $row, ?string $value): void
    {
        if ($value !== null && $value !== '') {
            $sheet->setCellValueExplicit([$col, $row], $value, DataType::TYPE_STRING); // ID numbers keep their leading zeros
        }
    }

    private function date(Worksheet $sheet, int $col, int $row, Enrolment $e): void
    {
        if ($e->sor_issued_on !== null) {
            $sheet->setCellValue([$col, $row], ExcelDate::PHPToExcel($e->sor_issued_on->format('Y-m-d')));
            $sheet->getStyle([$col, $row])->getNumberFormat()->setFormatCode('yyyy/mm/dd');
        }
    }

    /** @param  list<int>  $widths */
    private function widths(Worksheet $sheet, array $widths): void
    {
        foreach ($widths as $i => $w) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i + 1))->setWidth($w);
        }
        $sheet->freezePane('A2');
        $sheet->getStyle('1:1')->getFont()->setBold(true);
    }

    private function write(Spreadsheet $book): string
    {
        $file = tempnam(sys_get_temp_dir(), 'mict');
        (new Xlsx($book))->setPreCalculateFormulas(false)->save($file);
        $bytes = (string) file_get_contents($file);
        @unlink($file);

        return $bytes;
    }
}
