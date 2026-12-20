<?php

declare(strict_types=1);

namespace App\Reports;

use App\Audit\AuditLogger;
use App\Documents\AcceptanceLetter;
use App\Documents\DocumentRegister;
use App\Documents\FieldDictionary;
use App\Documents\Induction;
use App\Documents\Letterhead;
use App\Documents\PdfDocument;
use App\Learners\IdNumbers;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\IssuedDocument;
use App\Models\Tenant;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * SF-4c (Muzi, 19 Dec 2026: no SETA enrolment report exists, "please develop for our internal use"): the class's
 * learners as the SETA registers them, on the academy letterhead, as a PDF and as a styled Excel sheet (header block
 * with the logo and details, frozen headings, filters, landscape and fit to one page wide). Both are numbered in the
 * register; the PDF carries the QR check. It holds ID numbers, so only staff who export reports get it, and every
 * export is audited.
 */
final class EnrolmentReport
{
    public const COLUMNS = ['No.', 'Surname', 'First names', 'ID number', 'Date of birth', 'Gender', 'Population group', 'Disability', 'Citizenship',
        'Home language', 'Employment status', 'Phone', 'Email', 'Registered', 'Status', 'Learner agreement', 'Induction', 'Acceptance letter'];

    /** The PDF leaves out e-mail and home language (they are in the Excel sheet) so the page stays readable. */
    public const PDF_SKIP = [9, 12];

    public function __construct(private readonly DocumentRegister $register, private readonly AuditLogger $audit) {}

    /** @return array{class: array<string, string|null>, rows: list<list<string>>} */
    public function data(Cohort $cohort): array
    {
        $cohort->loadMissing(['centre', 'programme', 'project', 'version']);
        $qual = $cohort->version->qualifications()->orderBy('position')->first();
        $enrolments = Enrolment::query()->with(['learner', 'induction'])->where('cohort_id', $cohort->id)->get()
            ->sortBy(fn (Enrolment $e) => [in_array($e->status, Enrolment::CURRENT, true) ? 0 : 1, $e->learner->surname, $e->learner->first_names])->values();
        $rows = [];
        foreach ($enrolments as $i => $e) {
            $l = $e->learner;
            $p = FieldDictionary::profile($l);
            $letter = AcceptanceLetter::current($e);
            $rows[] = [(string) ($i + 1), $l->surname, $l->first_names, (string) IdNumbers::reveal($l->id_number_encrypted), (string) $l->date_of_birth?->format('Y-m-d'),
                ucfirst((string) $l->gender), (string) $p['learner.equity'], (string) $p['learner.disabled'], (string) $p['learner.citizenship'], (string) $p['learner.home_language'],
                (string) $p['learner.employed'], (string) $l->phone, (string) $l->email, $e->seat_taken_at->copy()->tz(config('app.display_timezone'))->format('Y-m-d'),
                ucfirst(str_replace('_', ' ', $e->status)).($e->reason ? ' ('.$e->reason.')' : ''),
                match ($e->contract_status) {
                    'signed' => 'Signed', 'pending' => 'Waiting for signatures', default => 'Not needed'
                },
                match (Induction::status($e->induction)) {
                    'complete' => 'Signed', 'learner_signed' => 'Waiting for the academy', default => 'Not signed'
                },
                $letter !== null ? $letter->number : '—'];
        }

        return ['class' => [
            'Programme' => $qual->title ?? $cohort->programme->title, 'SAQA ID' => $qual?->saqa_id, 'NQF level' => $qual?->nqf_level !== null ? (string) $qual->nqf_level : null,
            'Quality partner' => $cohort->programme->quality_body, 'Funded through' => $cohort->project?->funding_seta, 'SETA contract' => $cohort->project?->contract_number,
            'Class' => $cohort->name, 'Training centre' => $cohort->centre->name, 'Start date' => $cohort->starts_on->format('Y-m-d'), 'End date' => $cohort->ends_on?->format('Y-m-d'),
            'Learners' => (string) $enrolments->filter(fn (Enrolment $e) => in_array($e->status, Enrolment::CURRENT, true))->count().' current of '.$enrolments->count(),
        ], 'rows' => $rows];
    }

    /** The PDF, numbered and QR-checkable. */
    public function pdf(Tenant $tenant, Cohort $cohort, User $actor): string
    {
        $data = $this->data($cohort);
        $doc = $this->register->reserve($tenant, 'enrolment_report', 'SETA enrolment report: '.$cohort->name, $cohort, $cohort->centre_id, $actor);
        $keep = fn (array $row) => array_values(array_diff_key($row, array_flip(self::PDF_SKIP)));
        $data['rows'] = array_map($keep, $data['rows']);
        $pdf = PdfDocument::render('documents.enrolment-report', ['data' => $data, 'columns' => $keep(self::COLUMNS), 'doc' => $doc,
            'lh' => Letterhead::for($tenant, $cohort->centre), 'qr' => DocumentRegister::qr(DocumentRegister::checkUrl($tenant, $doc))], 'A4', 'landscape');
        $this->register->seal($doc, $pdf, $actor);
        $this->audit->record('reports.enrolment_report', $cohort, null, ['format' => 'pdf', 'learners' => count($data['rows']), 'document' => $doc->number], $actor);

        return $pdf;
    }

    /** The Excel sheet, numbered (the number is in its header and footer). */
    public function xlsx(Tenant $tenant, Cohort $cohort, User $actor): string
    {
        $data = $this->data($cohort);
        $lh = Letterhead::for($tenant, $cohort->centre);
        $doc = $this->register->reserve($tenant, 'enrolment_report', 'SETA enrolment report (Excel): '.$cohort->name, $cohort, $cohort->centre_id, $actor);
        $book = new Spreadsheet;
        $book->getProperties()->setCreator($lh['name'])->setTitle('SETA enrolment report: '.$cohort->name)->setCompany($lh['name']);
        $sheet = $book->getActiveSheet()->setTitle('Enrolment report');
        $colour = ltrim($lh['colour'], '#');
        $last = chr(ord('A') + count(self::COLUMNS) - 1);
        $logoCols = 0;
        if ($lh['logo'] !== null && preg_match('#^data:image/(png|jpeg);base64,(.+)$#', $lh['logo'], $m)) {
            $file = tempnam(sys_get_temp_dir(), 'logo').'.'.($m[1] === 'png' ? 'png' : 'jpg');
            file_put_contents($file, (string) base64_decode($m[2]));
            $logo = new Drawing;
            $logo->setPath($file)->setHeight(56)->setCoordinates('A1')->setWorksheet($sheet);
            $logoCols = 2;
        }
        $start = chr(ord('A') + $logoCols);
        $lines = [
            [$lh['name'].($lh['trading'] ? ' t/a '.$lh['trading'] : ''), 14, true],
            [collect([$lh['registration'] ? 'Reg. '.$lh['registration'] : null, $lh['accreditation'] ? 'QCTO accreditation '.$lh['accreditation'] : null, $lh['sdp'] ? 'SDP '.$lh['sdp'] : null, $lh['seta']])->filter()->implode('  |  '), 9, false],
            [$lh['centre'] !== null ? collect([$lh['centre']['name'].($lh['centre']['address'] ? ': '.$lh['centre']['address'] : ''), $lh['centre']['phone'], $lh['centre']['email']])->filter()->implode('  |  ') : collect([$lh['address'], $lh['phone'], $lh['email']])->filter()->implode('  |  '), 9, false],
            ['SETA enrolment report: '.$cohort->name, 12, true],
            [collect($data['class'])->filter()->map(fn ($v, $k) => "{$k}: {$v}")->implode('   ·   '), 9, false],
            ['Document '.$doc->number.' · exported '.now(config('app.display_timezone'))->format('j F Y H:i').' · contains ID numbers: keep it safe (POPIA)', 8, false],
        ];
        foreach ($lines as $r => [$text, $size, $bold]) {
            $cell = $start.($r + 1);
            $sheet->setCellValue($cell, $text);
            $sheet->mergeCells($cell.':'.$last.($r + 1));
            $sheet->getStyle($cell)->getFont()->setSize($size)->setBold($bold);
        }
        $head = 8;
        $sheet->fromArray(self::COLUMNS, null, 'A'.$head);
        $sheet->getStyle("A{$head}:{$last}{$head}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $colour]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        foreach ($data['rows'] as $i => $row) {
            foreach ($row as $c => $value) { // as text, so ID numbers and phones keep their leading zeros
                $sheet->setCellValueExplicit(chr(ord('A') + $c).($head + 1 + $i), $value, DataType::TYPE_STRING);
            }
        }
        $end = $head + max(1, count($data['rows']));
        $sheet->getStyle("A{$head}:{$last}{$end}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('D9DBE6');
        foreach (range(0, count(self::COLUMNS) - 1) as $c) {
            $sheet->getColumnDimension(chr(ord('A') + $c))->setAutoSize(true);
        }
        $sheet->freezePane('A'.($head + 1));
        $sheet->setAutoFilter("A{$head}:{$last}{$end}");
        $setup = $sheet->getPageSetup();
        $setup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $setup->setRowsToRepeatAtTopByStartAndEnd($head, $head);
        $sheet->getHeaderFooter()->setOddFooter('&L&8'.$doc->number.'&C&8Page &P of &N&R&8Developed and Maintained by Mayura Consultancy Services');
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        (new Xlsx($book))->save($file);
        $bytes = (string) file_get_contents($file);
        @unlink($file);
        $this->register->seal($doc, $bytes, $actor);
        $this->audit->record('reports.enrolment_report', $cohort, null, ['format' => 'xlsx', 'learners' => count($data['rows']), 'document' => $doc->number], $actor);

        return $bytes;
    }

    public static function issued(Cohort $cohort): ?IssuedDocument
    {
        return IssuedDocument::query()->where('kind', 'enrolment_report')->where('subject_id', $cohort->id)->latest('issued_at')->first();
    }
}
